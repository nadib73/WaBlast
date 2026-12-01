import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
    Browsers,
    DisconnectReason,
    fetchLatestBaileysVersion,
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
const SESSIONS_ROOT = path.resolve(__dirname, '..', '.waha-sessions');

fs.mkdirSync(SESSIONS_ROOT, { recursive: true });

const logger = pino({ level: process.env.WA_LOG_LEVEL || 'warn' });

/**
 * State per nama sesi:
 * { name, status: 'STARTING' | 'SCAN_QR_CODE' | 'WORKING' | 'STOPPED' | 'FAILED', qr: string|null, sock, starting: bool, me: object|null }
 */
const sessions = new Map();

function sessionDir(name) {
    const safe = name.replace(/[^a-zA-Z0-9_-]/g, '_');
    return path.join(SESSIONS_ROOT, safe);
}

function hasSavedSession(name) {
    return fs.existsSync(path.join(sessionDir(name), 'creds.json'));
}

async function startSession(name = 'default') {
    let record = sessions.get(name);
    if (record && (record.starting || record.status === 'WORKING' || record.status === 'SCAN_QR_CODE' || record.status === 'STARTING')) {
        return record;
    }

    record = {
        name,
        status: 'STARTING',
        qr: null,
        sock: null,
        starting: true,
        me: null,
    };
    sessions.set(name, record);

    try {
        const dir = sessionDir(name);
        fs.mkdirSync(dir, { recursive: true });

        const { state, saveCreds } = await useMultiFileAuthState(dir);

        let version;
        try {
            const latest = await fetchLatestBaileysVersion();
            version = latest.version;
        } catch {
            version = undefined;
        }

        const sock = makeWASocket({
            ...(version ? { version } : {}),
            auth: state,
            logger,
            printQRInTerminal: false,
            browser: Browsers.windows('WA Blast'),
            syncFullHistory: false,
            markOnlineOnConnect: false,
        });

        record.sock = sock;
        record.starting = false;

        sock.ev.on('creds.update', saveCreds);

        sock.ev.on('connection.update', (update) => {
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
                    record.status = 'STOPPED';
                    record.sock = null;
                    fs.rmSync(dir, { recursive: true, force: true });
                    sessions.delete(name);
                } else if (record.status !== 'STOPPED') {
                    console.log(`[WA-Gateway] Koneksi "${name}" tertutup (kode: ${statusCode ?? 'unknown'}), menyambung ulang...`);
                    record.sock = null;
                    record.status = 'STOPPED';
                    setTimeout(() => {
                        startSession(name).catch((err) => {
                            console.error('[WA-Gateway] Gagal reconnect:', err.message);
                        });
                    }, 2500);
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

async function logoutSession(name = 'default') {
    const record = sessions.get(name);
    const dir = sessionDir(name);

    if (record) {
        record.status = 'STOPPED';
        record.qr = null;
        try {
            await record.sock?.logout();
        } catch {
            try {
                record.sock?.end(undefined);
            } catch {
                // ignore
            }
        }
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
    if (raw.endsWith('@s.whatsapp.net') || raw.endsWith('@g.us')) {
        return raw;
    }
    if (raw.endsWith('@c.us')) {
        return raw.replace(/@c\.us$/, '@s.whatsapp.net');
    }
    const digits = raw.replace(/\D+/g, '');
    return `${digits}@s.whatsapp.net`;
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

            if (!text) {
                sendJson(res, 422, { message: 'Pesan tidak boleh kosong.' });
                return;
            }

            const check = await record.sock.onWhatsApp(jid.replace(/@.+$/, ''));
            if (Array.isArray(check) && check.length > 0 && check[0]?.exists === false) {
                sendJson(res, 422, { message: 'Nomor tidak terdaftar di WhatsApp.' });
                return;
            }

            const targetJid = (Array.isArray(check) && check[0]?.jid) ? check[0].jid : jid;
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

server.listen(PORT, '127.0.0.1', () => {
    console.log(`[WA-Gateway] Berjalan di http://localhost:${PORT} (tanpa Docker)`);
    if (hasSavedSession('default')) {
        console.log('[WA-Gateway] Menemukan sesi tersimpan "default", menyambungkan ulang otomatis...');
        startSession('default').catch((err) => {
            console.error('[WA-Gateway] Gagal memulihkan sesi:', err.message);
        });
    }
});
