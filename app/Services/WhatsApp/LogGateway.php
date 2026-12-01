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
    public function status(): array
    {
        return [
            'connected' => true,
            'status' => 'LOG (mode development)',
            'needs_start' => false,
            'raw' => [],
        ];
    }

    public function qr(): ?string
    {
        return null;
    }

    public function start(): array
    {
        return [
            'ok' => true,
            'message' => 'Mode log: tidak perlu koneksi WhatsApp.',
            'raw' => [],
        ];
    }

    public function logout(): array
    {
        return [
            'ok' => true,
            'message' => 'Mode log: tidak ada sesi untuk dihapus.',
        ];
    }

    public function send(string $phone, string $message): SendResult
    {
        Log::info('[WA-LOG] Pesan terkirim (simulasi)', [
            'phone' => PhoneNumber::normalize($phone) ?? $phone,
            'message' => $message,
        ]);

        return SendResult::ok(['driver' => 'log']);
    }
}
