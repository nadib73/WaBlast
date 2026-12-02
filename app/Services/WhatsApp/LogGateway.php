<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppGateway;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;

/**
 * Gateway "palsu" untuk development: tidak mengirim apa pun,
 * hanya mencatat ke log lalu menganggap berhasil.
 */
class LogGateway implements WhatsAppGateway
{
    public function status(?string $session = null): array
    {
        return [
            'connected' => true,
            'status' => 'LOG (mode development)',
            'needs_start' => false,
            'raw' => ['session' => $session ?? (string) config('wa.waha.session', 'default')],
        ];
    }

    public function qr(?string $session = null): ?string
    {
        return null;
    }

    public function start(?string $session = null): array
    {
        return [
            'ok' => true,
            'message' => 'Mode log: tidak perlu koneksi WhatsApp.',
            'raw' => [],
        ];
    }

    public function logout(?string $session = null): array
    {
        return [
            'ok' => true,
            'message' => 'Mode log: tidak ada sesi untuk dihapus.',
        ];
    }

    public function send(string $phone, string $message, ?string $session = null): SendResult
    {
        $resolvedSession = $session ?? (string) config('wa.waha.session', 'default');

        Log::info('[WA-LOG] Pesan terkirim (simulasi)', [
            'session' => $resolvedSession,
            'phone' => PhoneNumber::normalize($phone) ?? $phone,
            'message' => $message,
        ]);

        return SendResult::ok(['driver' => 'log', 'session' => $resolvedSession]);
    }

    public function contacts(?string $session = null): array
    {
        return [];
    }

    public function groups(?string $session = null): array
    {
        return [];
    }
}
