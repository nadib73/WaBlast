<?php

return [

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Gateway Driver
    |--------------------------------------------------------------------------
    |
    | Supported: "log", "waha"
    |
    | "log"  -> pesan hanya ditulis ke log, tidak dikirim (untuk development).
    | "waha" -> kirim lewat WAHA (WhatsApp HTTP API).
    |
    */

    'driver' => env('WA_DRIVER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | WAHA (WhatsApp HTTP API)
    |--------------------------------------------------------------------------
    */

    'waha' => [
        'base_url' => env('WAHA_BASE_URL', 'http://127.0.0.1:3000'),
        'api_key' => env('WAHA_API_KEY', ''),
        'session' => env('WAHA_SESSION', 'default'),
        'timeout' => (int) env('WAHA_TIMEOUT', 30),
        'status_timeout' => (int) env('WAHA_STATUS_TIMEOUT', 5),
        'auto_start' => (bool) env('WAHA_AUTO_START', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Blast Behaviour
    |--------------------------------------------------------------------------
    |
    | Delay acak antar pesan (detik) dan batas maksimal pesan per hari.
    |
    */

    'delay_min' => (int) env('WA_DELAY_MIN', 10),
    'delay_max' => (int) env('WA_DELAY_MAX', 30),
    'daily_limit' => (int) env('WA_DAILY_LIMIT', 100),

];
