<?php

namespace App\Http\Controllers;

use App\Contracts\WhatsAppGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class WhatsAppConnectionController extends Controller
{
    public function index(WhatsAppGateway $gateway): View
    {
        $driver = config('wa.driver');
        $status = $gateway->status();
        $qr = null;

        if ($driver === 'waha' && ! $status['connected']) {
            if ($status['needs_start']) {
                $gateway->start();
                $status = $gateway->status();
            }

            $qr = $this->qrFor($gateway, $status);
        }

        return view('whatsapp.index', compact('driver', 'status', 'qr'));
    }

    /**
     * Endpoint polling untuk halaman koneksi: status sesi + QR terbaru.
     */
    public function status(WhatsAppGateway $gateway): JsonResponse
    {
        $status = $gateway->status();

        return response()->json([
            'connected' => $status['connected'],
            'status' => $status['status'],
            'qr' => config('wa.driver') === 'waha' && ! $status['connected']
                ? $this->qrFor($gateway, $status)
                : null,
        ]);
    }

    public function start(WhatsAppGateway $gateway): RedirectResponse
    {
        $result = $gateway->start();

        return redirect()->route('whatsapp.index')
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function logout(WhatsAppGateway $gateway): RedirectResponse
    {
        $result = $gateway->logout();

        return redirect()->route('whatsapp.index')
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /**
     * QR hanya tersedia saat WAHA menunggu scan.
     *
     * @param  array{connected: bool, status: string, needs_start: bool, raw: array}  $status
     */
    private function qrFor(WhatsAppGateway $gateway, array $status): ?string
    {
        return $status['status'] === 'SCAN_QR_CODE' ? $gateway->qr() : null;
    }
}
