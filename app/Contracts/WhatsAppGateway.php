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
     * Kirim pesan teks ke satu nomor atau JID grup.
     */
    public function send(string $phone, string $message, ?string $session = null): SendResult;

    /**
     * Ambil daftar kontak dari sesi perangkat yang terhubung.
     *
     * @return array<int, array{id: string, phone: string, name: ?string}>
     */
    public function contacts(?string $session = null): array;

    /**
     * Ambil daftar grup WhatsApp yang diikuti sesi perangkat yang terhubung.
     *
     * @return array<int, array{id: string, subject: string, size: int}>
     */
    public function groups(?string $session = null): array;
}
