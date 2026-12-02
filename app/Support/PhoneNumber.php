<?php

namespace App\Support;

class PhoneNumber
{
    /**
     * Normalisasi nomor telepon Indonesia menjadi format 62xxxxxxxxxx.
     * Mengembalikan null bila nomor tidak valid.
     */
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        } elseif (str_starts_with($digits, '620')) {
            $digits = '62'.substr($digits, 3);
        }

        if (! preg_match('/^62\d{8,13}$/', $digits)) {
            return null;
        }

        return $digits;
    }

    public static function isValid(?string $raw): bool
    {
        return self::normalize($raw) !== null;
    }

    public static function isJid(string $value): bool
    {
        return str_ends_with($value, '@g.us')
            || str_ends_with($value, '@s.whatsapp.net')
            || str_ends_with($value, '@c.us')
            || str_ends_with($value, '@lid');
    }

    public static function isGroupJid(string $value): bool
    {
        return str_ends_with($value, '@g.us');
    }

    /**
     * Ubah nomor menjadi chat id WhatsApp, contoh: 628123456789@c.us.
     * Bila sudah berupa JID (misal grup @g.us), kembalikan apa adanya.
     */
    public static function toChatId(string $phone): string
    {
        if (self::isJid($phone)) {
            return $phone;
        }

        $normalized = self::normalize($phone) ?? $phone;

        return $normalized.'@c.us';
    }

    /**
     * Format tampilan, contoh: 628123456789 -> +62 812-3456-789
     */
    public static function format(?string $phone): string
    {
        $normalized = self::normalize($phone);

        if ($normalized === null) {
            return (string) $phone;
        }

        $local = substr($normalized, 2);

        return '+62 '.trim(chunk_split($local, 4, ' '));
    }
}
