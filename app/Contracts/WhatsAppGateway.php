<?php

namespace App\Contracts;

use App\Services\WhatsApp\SendResult;

interface WhatsAppGateway
{
    /**
     * Cek status koneksi ke WhatsApp.
     *
     * "needs_start" bernilai true bila sesi belum ada atau berhenti,
     * sehingga perlu dimulai sebelum QR bisa ditampilkan.
     *
     * @return array{connected: bool, status: string, needs_start: bool, raw: array<string, mixed>}
     */
    public function status(?string $session = null): array;

    /**
     * Ambil QR code sebagai data URI (image/png) atau null bila tidak tersedia.
     */
    public function qr(?string $session = null): ?string;

    /**
     * Mulai / inisialisasi sesi.
     *
     * @return array{ok: bool, message: string, raw: array<string, mixed>}
     */
    public function start(?string $session = null): array;

    /**
     * Logout dan hapus sesi.
     *
     * @return array{ok: bool, message: string}
     */
    public function logout(?string $session = null): array;

    /**
     * Kirim pesan teks ke satu nomor.
     */
    public function send(string $phone, string $message, ?string $session = null): SendResult;
}
