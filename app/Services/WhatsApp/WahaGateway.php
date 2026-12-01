<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppGateway;
use App\Support\PhoneNumber;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WahaGateway implements WhatsAppGateway
{
    private string $baseUrl;

    private string $apiKey;

    private string $session;

    private int $timeout;

    private int $statusTimeout;

    /**
     * Status sesi WAHA yang berarti sesi harus (di)mulai ulang.
     */
    private const RESTARTABLE_STATUSES = ['STOPPED', 'FAILED'];

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('wa.waha.base_url'), '/');
        $this->apiKey = (string) config('wa.waha.api_key');
        $this->session = (string) config('wa.waha.session', 'default');
        $this->timeout = (int) config('wa.waha.timeout', 30);
        $this->statusTimeout = (int) config('wa.waha.status_timeout', 5);
    }

    protected function http(?int $timeout = null): PendingRequest
    {
        $timeout ??= $this->timeout;

        return Http::baseUrl($this->baseUrl)
            ->withHeaders(['X-Api-Key' => $this->apiKey])
            ->connectTimeout(max(1, min(5, $timeout)))
            ->timeout($timeout)
            ->acceptJson();
    }

    public function status(): array
    {
        try {
            $response = $this->http($this->statusTimeout)->get('api/sessions/'.urlencode($this->session));

            if ($response->status() === 404) {
                return ['connected' => false, 'status' => 'Belum ada sesi', 'needs_start' => true, 'raw' => []];
            }

            if (! $response->successful()) {
                return [
                    'connected' => false,
                    'status' => 'HTTP '.$response->status(),
                    'needs_start' => false,
                    'raw' => (array) ($response->json() ?? []),
                ];
            }

            $data = (array) ($response->json() ?? []);
            $status = (string) ($data['status'] ?? 'UNKNOWN');

            return [
                'connected' => $status === 'WORKING',
                'status' => $status,
                'needs_start' => in_array($status, self::RESTARTABLE_STATUSES, true),
                'raw' => $data,
            ];
        } catch (Throwable $e) {
            return [
                'connected' => false,
                'status' => 'Tidak dapat terhubung ke WAHA: '.$e->getMessage(),
                'needs_start' => false,
                'raw' => [],
            ];
        }
    }

    public function qr(): ?string
    {
        try {
            $response = $this->http($this->statusTimeout)
                ->withHeaders(['Accept' => 'image/png'])
                ->get('api/'.urlencode($this->session).'/auth/qr');

            $contentType = (string) $response->header('Content-Type');

            if ($response->successful() && str_contains($contentType, 'image')) {
                return 'data:'.$contentType.';base64,'.base64_encode($response->body());
            }

            return null;
        } catch (Throwable $e) {
            Log::warning('WAHA qr error', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function start(): array
    {
        try {
            $existing = $this->http($this->statusTimeout)->get('api/sessions/'.urlencode($this->session));

            if ($existing->successful()) {
                $currentStatus = (string) ($existing->json('status') ?? 'UNKNOWN');

                if (! in_array($currentStatus, self::RESTARTABLE_STATUSES, true)) {
                    return [
                        'ok' => true,
                        'message' => "Sesi sudah berjalan (status: {$currentStatus}).",
                        'raw' => (array) ($existing->json() ?? []),
                    ];
                }
            }

            if ($existing->status() === 404) {
                $response = $this->http()->post('api/sessions', [
                    'name' => $this->session,
                ]);
            } else {
                $response = $this->http()->post('api/sessions/'.urlencode($this->session).'/start');
            }

            return [
                'ok' => $response->successful(),
                'message' => $response->successful()
                    ? 'Sesi dimulai, silakan scan QR.'
                    : 'Gagal memulai sesi: HTTP '.$response->status(),
                'raw' => (array) ($response->json() ?? []),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Tidak dapat terhubung ke WAHA: '.$e->getMessage(),
                'raw' => [],
            ];
        }
    }

    public function logout(): array
    {
        try {
            $response = $this->http()->post('api/sessions/'.urlencode($this->session).'/logout');

            if ($response->successful() || $response->status() === 404) {
                return ['ok' => true, 'message' => 'Sesi berhasil di-logout.'];
            }

            return ['ok' => false, 'message' => 'Gagal logout: HTTP '.$response->status()];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Tidak dapat terhubung ke WAHA: '.$e->getMessage()];
        }
    }

    public function send(string $phone, string $message): SendResult
    {
        $phone = PhoneNumber::normalize($phone) ?? $phone;

        try {
            $response = $this->http()->post('api/sendText', [
                'session' => $this->session,
                'chatId' => PhoneNumber::toChatId($phone),
                'text' => $message,
            ]);

            if ($response->successful()) {
                return SendResult::ok((array) ($response->json() ?? []));
            }

            $body = $response->json() ?? $response->body();
            $error = is_array($body)
                ? (string) ($body['message'] ?? $body['error'] ?? 'HTTP '.$response->status())
                : (string) $body;

            return SendResult::fail($error, is_array($body) ? $body : ['body' => $body]);
        } catch (Throwable $e) {
            return SendResult::fail('Tidak dapat terhubung ke WAHA: '.$e->getMessage());
        }
    }
}
