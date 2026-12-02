import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
    Browsers,
    DisconnectReason,
    fetchLatestWaWebVersion,
    makeWASocket,
    useMultiFileAuthState,
} from '@whiskeysockets/baileys';
import QRCode from 'qrcode';
import pino from 'pino';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const rootEnvPath = path.resolve(__dirname, '..', '.env');

function loadDotEnv(filePath) {
    const out = {};
    if (!fs.existsSync(filePath)) {
        return out;
    }

    const content = fs.readFileSync(filePath, 'utf8');
    for (const rawLine of content.split(/\r?\n/)) {
        const line = rawLine.trim();
        if (!line || line.startsWith('#')) {
            continue;
        }
        const eq = line.indexOf('=');
        if (eq === -1) {
            continue;
        }
        const key = line.slice(0, eq).trim();
        let val = line.slice(eq + 1).trim();
        if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
            val = val.slice(1, -1);
        }
        out[key] = val;
    }
    return out;
}

const envFile = loadDotEnv(rootEnvPath);
const PORT = Number(process.env.WA_GATEWAY_PORT || 3000);
const API_KEY = process.env.WAHA_API_KEY ?? envFile.WAHA_API_KEY ?? '';
const DEFAULT_SESSION = process.env.WAHA_SESSION || envFile.WAHA_SESSION || 'default';
const SESSIONS_ROOT = path.resolve(__dirname, '..', '.waha-sessions');

fs.mkdirSync(SESSIONS_ROOT, { recursive: true });

const logger = pino({ level: process.env.WA_LOG_LEVEL || 'warn' });

const FALLBACK_WA_VERSION = [2, 3000, 1056658690];
let cachedWaVersion;

async function resolveBaileysVersion() {
    if (cachedWaVersion) {
        return cachedWaVersion;
    }

    try {
        const latestWeb = await Promise.race([
            fetchLatestWaWebVersion(),
            new Promise((_, reject) => setTimeout(() => reject(new Error('WA Web version lookup timeout')), 6000)),
        ]);
        if (latestWeb?.isLatest && Array.isArray(latestWeb.version)) {
            cachedWaVersion = latestWeb.version;
            return cachedWaVersion;
        }
    } catch {
        // Gunakan fallback versi WhatsApp Web modern bila gagal mengambil sw.js
    }

    return FALLBACK_WA_VERSION;
}

/**
 * State per nama sesi:
 * { name, status: 'STARTING' | 'SCAN_QR_CODE' | 'WORKING' | 'STOPPED' | 'FAILED', qr: string|null, sock, starting: bool, me: object|null, reconnectTimer: Timeout|null, disposed: bool, contacts: Map<string, {id: string, phone: string, name: string|null}> }
 */
const sessions = new Map();

function contactsFilePath(name) {
    return path.join(sessionDir(name), 'contacts-cache.json');
}

function loadCachedContacts(name) {
    const map = new Map();
    const filePath = contactsFilePath(name);
    if (!fs.existsSync(filePath)) {
        return map;
    }

    try {
        const items = JSON.parse(fs.readFileSync(filePath, 'utf8'));
        if (Array.isArray(items)) {
            for (const item of items) {
                if (item?.phone) {
                    map.set(item.phone, {
                        id: String(item.id || `${item.phone}@s.whatsapp.net`),
                        phone: String(item.phone),
                        name: item.name ? String(item.name) : null,
                    });
                }
            }
        }
    } catch {
        // Abaikan cache korup
    }

    return map;
}

function saveCachedContacts(record) {
    try {
        const dir = sessionDir(record.name);
        fs.mkdirSync(dir, { recursive: true });
        fs.writeFileSync(contactsFilePath(record.name), JSON.stringify(Array.from(record.contacts.values())), 'utf8');
    } catch {
        // Abaikan kegagalan tulis cache
    }
}

function extractContactPhone(contact) {
    const candidates = [contact?.phoneNumber, contact?.jid, contact?.id];
    for (const raw of candidates) {
        if (!raw || typeof raw !== 'string') {
            continue;
        }
        if (raw.endsWith('@g.us') || raw.endsWith('@broadcast') || raw.endsWith('@lid')) {
            continue;
        }
        if (raw.endsWith('@s.whatsapp.net') || raw.endsWith('@c.us')) {
            const digits = raw.split('@')[0].split(':')[0].replace(/\D+/g, '');
            if (digits.length >= 8 && digits.length <= 16) {
                return digits;
            }
        }
    }
    return null;
}

function upsertSessionContacts(record, items) {
    if (!Array.isArray(items) || items.length === 0) {
        return;
    }

    let changed = false;
    for (const item of items) {
        const phone = extractContactPhone(item);
        if (!phone) {
            continue;
        }

        const existing = record.contacts.get(phone);
        const incomingName = [item?.name, item?.notify, item?.verifiedName]
            .find((val) => typeof val === 'string' && val.trim() !== '')
            ?.trim() || null;

        const nextName = incomingName || existing?.name || null;
        const nextId = String(item?.phoneNumber || item?.jid || item?.id || existing?.id || `${phone}@s.whatsapp.net`);

        if (!existing || existing.name !== nextName || existing.id !== nextId) {
            record.contacts.set(phone, { id: nextId, phone, name: nextName });
            changed = true;
        }
    }

    if (changed) {
        saveCachedContacts(record);
    }
}

function sessionDir(name) {
    const safe = name.replace(/[^a-zA-Z0-9_-]/g, '_');
    return path.join(SESSIONS_ROOT, safe);
}

function hasSavedSession(name) {
    const credsPath = path.join(sessionDir(name), 'creds.json');
    if (!fs.existsSync(credsPath)) {
        return false;
    }
    try {
        const creds = JSON.parse(fs.readFileSync(credsPath, 'utf8'));
        return Boolean(creds?.registered || creds?.me);
    } catch {
        return false;
    }
}

async function startSession(name = DEFAULT_SESSION) {
    let record = sessions.get(name);
    if (record && !record.disposed && (record.starting || record.status === 'WORKING' || record.status === 'SCAN_QR_CODE' || record.status === 'STARTING')) {
        return record;
    }

    if (record?.reconnectTimer) {
        clearTimeout(record.reconnectTimer);
    }

    record = {
        name,
        status: 'STARTING',
        qr: null,
        sock: null,
        starting: true,
        me: null,
        reconnectTimer: null,
        disposed: false,
        contacts: loadCachedContacts(name),
    };
    sessions.set(name, record);

    try {
        const dir = sessionDir(name);
        if (!hasSavedSession(name)) {
            fs.rmSync(dir, { recursive: true, force: true });
        }
        fs.mkdirSync(dir, { recursive: true });

        const { state, saveCreds } = await useMultiFileAuthState(dir);
        const version = await resolveBaileysVersion();

        if (record.disposed) {
            record.starting = false;
            return record;
        }

        const sock = makeWASocket({
            ...(version ? { version } : {}),
            auth: state,
            logger,
            printQRInTerminal: false,
            browser: Browsers.ubuntu('Chrome'),
            syncFullHistory: false,
            markOnlineOnConnect: false,
        });

        record.sock = sock;
        record.starting = false;

        sock.ev.on('creds.update', saveCreds);

        sock.ev.on('contacts.upsert', (items) => {
            if (!record.disposed && record.sock === sock) {
                upsertSessionContacts(record, items);
            }
        });

        sock.ev.on('contacts.update', (items) => {
            if (!record.disposed && record.sock === sock) {
                upsertSessionContacts(record, items);
            }
        });

        sock.ev.on('messaging-history.set', (history) => {
            if (!record.disposed && record.sock === sock && Array.isArray(history?.contacts)) {
                upsertSessionContacts(record, history.contacts);
            }
        });

        sock.ev.on('connection.update', (update) => {
            if (record.disposed || record.sock !== sock) {
                return;
            }

            const { connection, lastDisconnect, qr } = update;

            if (qr) {
                record.qr = qr;
                record.status = 'SCAN_QR_CODE';
                console.log(`[WA-Gateway] Sesi "${name}" siap di-scan (buka menu Koneksi WA di browser).`);
            }

            if (connection === 'open') {
                record.qr = null;
                record.status = 'WORKING';
                record.me = sock.user || null;
                console.log(`[WA-Gateway] Sesi "${name}" TERHUBUNG sebagai ${sock.user?.id || 'WhatsApp'}.`);
            }

            if (connection === 'close') {
                record.qr = null;
                const statusCode = lastDisconnect?.error?.output?.statusCode;
                const loggedOut = statusCode === DisconnectReason.loggedOut;

                if (loggedOut) {
                    console.log(`[WA-Gateway] Sesi "${name}" logout. Menghapus kredensial sesi.`);
                    record.disposed = true;
                    record.status = 'STOPPED';
                    record.sock = null;
                    fs.rmSync(dir, { recursive: true, force: true });
                    sessions.delete(name);
                } else if (!record.disposed) {
                    const delayMs = statusCode === DisconnectReason.restartRequired ? 500 : 2500;
                    console.log(`[WA-Gateway] Koneksi "${name}" tertutup (kode: ${statusCode ?? 'unknown'}), menyambung ulang dalam ${delayMs}ms...`);
                    record.sock = null;
                    record.status = 'STARTING';
                    record.reconnectTimer = setTimeout(() => {
                        record.reconnectTimer = null;
                        if (record.disposed) {
                            return;
                        }
                        record.status = 'STOPPED';
                        startSession(name).catch((err) => {
                            console.error('[WA-Gateway] Gagal reconnect:', err.message);
                        });
                    }, delayMs);
                }
            }
        });
    } catch (err) {
        record.starting = false;
        record.status = 'FAILED';
        console.error(`[WA-Gateway] Gagal memulai sesi "${name}":`, err);
    }

    return record;
}

async function logoutSession(name = DEFAULT_SESSION) {
    const record = sessions.get(name);
    const dir = sessionDir(name);

    if (record) {
        record.disposed = true;
        record.status = 'STOPPED';
        record.qr = null;
        if (record.reconnectTimer) {
            clearTimeout(record.reconnectTimer);
            record.reconnectTimer = null;
        }
        try {
            await record.sock?.logout();
        } catch {
            try {
                record.sock?.end(undefined);
            } catch {
                // ignore
            }
        }
        record.sock = null;
        sessions.delete(name);
    }

    fs.rmSync(dir, { recursive: true, force: true });
}

function sendJson(res, status, payload) {
    const body = JSON.stringify(payload);
    res.writeHead(status, {
        'Content-Type': 'application/json; charset=utf-8',
        'Content-Length': Buffer.byteLength(body),
    });
    res.end(body);
}

function readJsonBody(req) {
    return new Promise((resolve, reject) => {
        const chunks = [];
        req.on('data', (chunk) => chunks.push(chunk));
        req.on('end', () => {
            if (chunks.length === 0) {
                resolve({});
                return;
            }
            try {
                resolve(JSON.parse(Buffer.concat(chunks).toString('utf8')));
            } catch (err) {
                reject(err);
            }
        });
        req.on('error', reject);
    });
}

function toBaileysJid(chatId) {
    const raw = String(chatId || '').trim();
    if (raw.endsWith('@s.whatsapp.net') || raw.endsWith('@g.us') || raw.endsWith('@lid')) {
        return raw;
    }
    if (raw.endsWith('@c.us')) {
        const prefix = raw.replace(/@c\.us$/, '').replace(/\D+/g, '');
        return prefix ? `${prefix}@s.whatsapp.net` : '';
    }
    const digits = raw.replace(/\D+/g, '');
    return digits ? `${digits}@s.whatsapp.net` : '';
}

const server = http.createServer(async (req, res) => {
    const url = new URL(req.url || '/', `http://localhost:${PORT}`);
    const pathname = url.pathname.replace(/\/+$/, '') || '/';
    const method = (req.method || 'GET').toUpperCase();

    if (pathname === '/' && method === 'GET') {
        sendJson(res, 200, {
            engine: 'wa-blast-baileys-gateway',
            ok: true,
            sessions: Array.from(sessions.values()).map((s) => ({ name: s.name, status: s.status })),
        });
        return;
    }

    if (API_KEY !== '') {
        const provided = req.headers['x-api-key'] || '';
        if (provided !== API_KEY) {
            sendJson(res, 401, { error: 'Unauthorized: X-Api-Key tidak cocok.' });
            return;
        }
    }

    try {
        // GET /api/sessions
        if (pathname === '/api/sessions' && method === 'GET') {
            sendJson(
                res,
                200,
                Array.from(sessions.values()).map((record) => ({
                    name: record.name,
                    status: record.status,
                    me: record.me,
                })),
            );
            return;
        }

        // GET /api/sessions/:session
        const sessionMatch = pathname.match(/^\/api\/sessions\/([^/]+)$/);
        if (sessionMatch && method === 'GET') {
            const name = decodeURIComponent(sessionMatch[1]);
            const record = sessions.get(name);
            if (!record) {
                sendJson(res, 404, { message: 'Session not found' });
                return;
            }
            sendJson(res, 200, {
                name: record.name,
                status: record.status,
                me: record.me,
            });
            return;
        }

        // POST /api/sessions
        if (pathname === '/api/sessions' && method === 'POST') {
            const body = await readJsonBody(req);
            const name = String(body.name || 'default');
            const record = await startSession(name);
            sendJson(res, 201, { name: record.name, status: record.status });
            return;
        }

        // POST /api/sessions/:session/start
        const startMatch = pathname.match(/^\/api\/sessions\/([^/]+)\/start$/);
        if (startMatch && method === 'POST') {
            const name = decodeURIComponent(startMatch[1]);
            const record = await startSession(name);
            sendJson(res, 200, { name: record.name, status: record.status });
            return;
        }

        // POST /api/sessions/:session/logout
        const logoutMatch = pathname.match(/^\/api\/sessions\/([^/]+)\/logout$/);
        if (logoutMatch && method === 'POST') {
            const name = decodeURIComponent(logoutMatch[1]);
            await logoutSession(name);
            sendJson(res, 200, { ok: true });
            return;
        }

        // GET /api/:session/auth/qr
        const qrMatch = pathname.match(/^\/api\/([^/]+)\/auth\/qr$/);
        if (qrMatch && (method === 'GET' || method === 'POST')) {
            const name = decodeURIComponent(qrMatch[1]);
            const record = sessions.get(name);
            if (!record || !record.qr) {
                sendJson(res, 404, { message: 'QR belum tersedia' });
                return;
            }

            const pngBuffer = await QRCode.toBuffer(record.qr, {
                type: 'png',
                margin: 2,
                width: 320,
            });

            res.writeHead(200, {
                'Content-Type': 'image/png',
                'Content-Length': pngBuffer.length,
                'Cache-Control': 'no-store',
            });
            res.end(pngBuffer);
            return;
        }

        // GET /api/:session/contacts
        const contactsMatch = pathname.match(/^\/api\/([^/]+)\/contacts$/);
        if (contactsMatch && method === 'GET') {
            const name = decodeURIComponent(contactsMatch[1]);
            const record = sessions.get(name);
            if (!record || record.status !== 'WORKING') {
                sendJson(res, 422, { message: 'Sesi WhatsApp belum terhubung (WORKING).' });
                return;
            }
            sendJson(res, 200, Array.from(record.contacts.values()));
            return;
        }

        // GET /api/:session/groups
        const groupsMatch = pathname.match(/^\/api\/([^/]+)\/groups$/);
        if (groupsMatch && method === 'GET') {
            const name = decodeURIComponent(groupsMatch[1]);
            const record = sessions.get(name);
            if (!record || record.status !== 'WORKING' || !record.sock) {
                sendJson(res, 422, { message: 'Sesi WhatsApp belum terhubung (WORKING).' });
                return;
            }

            const participating = await record.sock.groupFetchAllParticipating();
            const groups = Object.values(participating || {}).map((group) => ({
                id: String(group.id),
                subject: String(group.subject || 'Grup Tanpa Nama'),
                size: Array.isArray(group.participants) ? group.participants.length : Number(group.size || 0),
            }));

            sendJson(res, 200, groups);
            return;
        }

        // POST /api/sendText
        if (pathname === '/api/sendText' && method === 'POST') {
            const body = await readJsonBody(req);
            const sessionName = String(body.session || 'default');
            const record = sessions.get(sessionName);

            if (!record || record.status !== 'WORKING' || !record.sock) {
                sendJson(res, 422, { message: 'Sesi WhatsApp belum terhubung (WORKING).' });
                return;
            }

            const jid = toBaileysJid(body.chatId);
            const text = String(body.text || '');

            if (!jid) {
                sendJson(res, 422, { message: 'Nomor tujuan tidak valid.' });
                return;
            }

            if (!text) {
                sendJson(res, 422, { message: 'Pesan tidak boleh kosong.' });
                return;
            }

            let targetJid = jid;
            if (!jid.endsWith('@g.us') && !jid.endsWith('@lid')) {
                const check = await record.sock.onWhatsApp(jid.replace(/@.+$/, ''));
                if (Array.isArray(check) && check.length > 0 && check[0]?.exists === false) {
                    sendJson(res, 422, { message: 'Nomor tidak terdaftar di WhatsApp.' });
                    return;
                }
                if (Array.isArray(check) && check[0]?.jid) {
                    targetJid = check[0].jid;
                }
            }

            const sent = await record.sock.sendMessage(targetJid, { text });

            sendJson(res, 201, {
                id: sent?.key?.id || null,
                to: targetJid,
            });
            return;
        }

        sendJson(res, 404, { error: 'Not Found' });
    } catch (err) {
        console.error('[WA-Gateway] Request error:', err);
        sendJson(res, 500, { message: err?.message || 'Internal Server Error' });
    }
});

server.on('error', (err) => {
    if (err?.code === 'EADDRINUSE') {
        console.log(`[WA-Gateway] Port ${PORT} sudah digunakan oleh instance gateway lain.`);
        process.exit(0);
    }
    console.error('[WA-Gateway] Server error:', err);
    process.exit(1);
});

function discoverSavedSessions() {
    if (!fs.existsSync(SESSIONS_ROOT)) {
        return [];
    }

    return fs
        .readdirSync(SESSIONS_ROOT, { withFileTypes: true })
        .filter((entry) => entry.isDirectory() && hasSavedSession(entry.name))
        .map((entry) => entry.name);
}

server.listen(PORT, () => {
    console.log(`[WA-Gateway] Berjalan di http://127.0.0.1:${PORT} & http://localhost:${PORT} (tanpa Docker)`);
    const savedNames = discoverSavedSessions();
    for (const sessionName of savedNames) {
        console.log(`[WA-Gateway] Menemukan sesi tersimpan "${sessionName}", menyambungkan ulang otomatis...`);
        startSession(sessionName).catch((err) => {
            console.error(`[WA-Gateway] Gagal memulihkan sesi "${sessionName}":`, err.message);
        });
    }
});
