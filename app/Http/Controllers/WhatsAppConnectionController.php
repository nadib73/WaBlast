<?php

namespace App\Http\Controllers;

use App\Contracts\WhatsAppGateway;
use App\Models\WhatsAppDevice;
use App\Services\WhatsApp\DeviceSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WhatsAppConnectionController extends Controller
{
    public function index(WhatsAppGateway $gateway, DeviceSyncService $syncService): View
    {
        $driver = (string) config('wa.driver');
        $devices = WhatsAppDevice::allEnsuringDefault();
        $deviceCards = [];
        $connectedCount = 0;

        foreach ($devices as $device) {
            $status = $this->statusOf($gateway, $device);
            $qr = null;

            if ($driver === 'waha' && ! $status['connected']) {
                if ($device->is_active && $status['needs_start']) {
                    $this->startOn($gateway, $device);
                    $status = $this->statusOf($gateway, $device);
                }

                $qr = $this->qrFor($gateway, $device, $status);
            }

            if ($status['connected']) {
                $connectedCount++;
                $device->syncPhoneFromGateway($status['raw']);

                if ($driver === 'waha' && $device->last_synced_at === null) {
                    $syncService->sync($device);
                }
            }

            $device->loadCount('groups');

            $deviceCards[] = [
                'device' => $device,
                'status' => $status,
                'qr' => $qr,
            ];
        }

        return view('whatsapp.index', compact('driver', 'deviceCards', 'connectedCount'));
    }

    /**
     * Endpoint polling untuk halaman koneksi: mendukung mode single default maupun seluruh perangkat (?all=1).
     */
    public function status(Request $request, WhatsAppGateway $gateway, DeviceSyncService $syncService): JsonResponse
    {
        $driver = (string) config('wa.driver');

        if ($request->boolean('all')) {
            $devices = WhatsAppDevice::allEnsuringDefault();
            $items = [];
            $connectedCount = 0;

            foreach ($devices as $device) {
                $status = $this->statusOf($gateway, $device);

                if ($status['connected']) {
                    $connectedCount++;
                    $device->syncPhoneFromGateway($status['raw']);

                    if ($driver === 'waha' && $device->last_synced_at === null) {
                        $syncService->sync($device);
                    }
                }

                $items[] = [
                    'id' => $device->id,
                    'name' => $device->name,
                    'session_name' => $device->session_name,
                    'is_active' => $device->is_active,
                    'phone' => $device->phone,
                    'formatted_phone' => $device->formatted_phone,
                    'connected' => $status['connected'],
                    'status' => $status['status'],
                    'qr' => $driver === 'waha' && ! $status['connected']
                        ? $this->qrFor($gateway, $device, $status)
                        : null,
                ];
            }

            return response()->json([
                'connected_count' => $connectedCount,
                'total_count' => count($items),
                'devices' => $items,
            ]);
        }

        $session = $request->query('session');
        $sessionName = is_string($session) && $session !== '' ? $session : null;
        $status = $sessionName !== null ? $gateway->status($sessionName) : $gateway->status();

        return response()->json([
            'connected' => $status['connected'],
            'status' => $status['status'],
            'qr' => $driver === 'waha' && ! $status['connected']
                ? ($status['status'] === 'SCAN_QR_CODE'
                    ? ($sessionName !== null ? $gateway->qr($sessionName) : $gateway->qr())
                    : null)
                : null,
        ]);
    }

    public function storeDevice(Request $request, WhatsAppGateway $gateway): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
        ]);

        $device = WhatsAppDevice::create([
            'name' => trim($data['name']),
            'session_name' => WhatsAppDevice::generateUniqueSessionName($data['name']),
            'is_active' => true,
        ]);

        if (config('wa.driver') === 'waha') {
            $this->startOn($gateway, $device);
        }

        return redirect()->route('whatsapp.index')
            ->with('success', "Perangkat \"{$device->name}\" berhasil ditambahkan. Silakan scan kode QR yang muncul.");
    }

    public function start(WhatsAppGateway $gateway): RedirectResponse
    {
        $device = WhatsAppDevice::ensureDefault();

        return $this->startDevice($device, $gateway);
    }

    public function startDevice(WhatsAppDevice $device, WhatsAppGateway $gateway): RedirectResponse
    {
        $result = $this->startOn($gateway, $device);

        return redirect()->route('whatsapp.index')
            ->with($result['ok'] ? 'success' : 'error', "[{$device->name}] ".$result['message']);
    }

    public function logout(WhatsAppGateway $gateway): RedirectResponse
    {
        $device = WhatsAppDevice::ensureDefault();

        return $this->logoutDevice($device, $gateway);
    }

    public function logoutDevice(WhatsAppDevice $device, WhatsAppGateway $gateway): RedirectResponse
    {
        $result = $this->logoutOn($gateway, $device);

        if ($result['ok']) {
            $device->phone = null;
            $device->last_synced_at = null;
            $device->save();
            $device->groups()->delete();
        }

        return redirect()->route('whatsapp.index')
            ->with($result['ok'] ? 'success' : 'error', "[{$device->name}] ".$result['message']);
    }

    public function syncDevice(WhatsAppDevice $device, WhatsAppGateway $gateway, DeviceSyncService $syncService): RedirectResponse
    {
        $status = $this->statusOf($gateway, $device);

        if (! $status['connected']) {
            return redirect()->route('whatsapp.index')
                ->with('error', "[{$device->name}] Perangkat belum terhubung. Hubungkan terlebih dahulu sebelum sinkronisasi.");
        }

        $summary = $syncService->sync($device);

        return redirect()->route('whatsapp.index')
            ->with(
                'success',
                "[{$device->name}] Sinkronisasi selesai: {$summary['contacts_added']} kontak baru, {$summary['contacts_updated']} kontak diperbarui, {$summary['groups_synced']} grup ditemukan.",
            );
    }

    public function toggleDevice(WhatsAppDevice $device): RedirectResponse
    {
        $device->is_active = ! $device->is_active;
        $device->save();

        $stateLabel = $device->is_active ? 'diaktifkan dalam rotasi pengiriman' : 'dinonaktifkan dari rotasi pengiriman';

        return redirect()->route('whatsapp.index')
            ->with('success', "Perangkat \"{$device->name}\" {$stateLabel}.");
    }

    public function destroyDevice(WhatsAppDevice $device, WhatsAppGateway $gateway): RedirectResponse
    {
        if (WhatsAppDevice::count() <= 1) {
            return redirect()->route('whatsapp.index')
                ->with('error', 'Minimal harus ada satu perangkat terdaftar.');
        }

        $name = $device->name;
        $this->logoutOn($gateway, $device);
        $device->delete();

        return redirect()->route('whatsapp.index')
            ->with('success', "Perangkat \"{$name}\" beserta sesinya berhasil dihapus.");
    }

    /**
     * @return array{connected: bool, status: string, needs_start: bool, raw: array<string, mixed>}
     */
    private function statusOf(WhatsAppGateway $gateway, WhatsAppDevice $device): array
    {
        $defaultSession = (string) config('wa.waha.session', 'default');

        return $device->session_name === $defaultSession
            ? $gateway->status()
            : $gateway->status($device->session_name);
    }

    /**
     * @return array{ok: bool, message: string, raw: array<string, mixed>}
     */
    private function startOn(WhatsAppGateway $gateway, WhatsAppDevice $device): array
    {
        $defaultSession = (string) config('wa.waha.session', 'default');

        return $device->session_name === $defaultSession
            ? $gateway->start()
            : $gateway->start($device->session_name);
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function logoutOn(WhatsAppGateway $gateway, WhatsAppDevice $device): array
    {
        $defaultSession = (string) config('wa.waha.session', 'default');

        return $device->session_name === $defaultSession
            ? $gateway->logout()
            : $gateway->logout($device->session_name);
    }

    /**
     * QR hanya tersedia saat WAHA menunggu scan.
     *
     * @param  array{connected: bool, status: string, needs_start: bool, raw: array<string, mixed>}  $status
     */
    private function qrFor(WhatsAppGateway $gateway, WhatsAppDevice $device, array $status): ?string
    {
        if ($status['status'] !== 'SCAN_QR_CODE') {
            return null;
        }

        $defaultSession = (string) config('wa.waha.session', 'default');

        return $device->session_name === $defaultSession
            ? $gateway->qr()
            : $gateway->qr($device->session_name);
    }
}
