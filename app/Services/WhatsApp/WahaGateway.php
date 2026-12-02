<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppGateway;
use App\Support\PhoneNumber;
use Illuminate\Http\Client\ConnectionException;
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

    private LocalGatewayProcess $localGateway;

    /**
     * Status sesi WAHA yang berarti sesi harus (di)mulai ulang.
     */
    private const RESTARTABLE_STATUSES = ['STOPPED', 'FAILED'];

    public function __construct(?LocalGatewayProcess $localGateway = null)
    {
        $this->baseUrl = rtrim((string) config('wa.waha.base_url'), '/');
        $this->apiKey = (string) config('wa.waha.api_key');
        $this->session = (string) config('wa.waha.session', 'default');
        $this->timeout = (int) config('wa.waha.timeout', 30);
        $this->statusTimeout = (int) config('wa.waha.status_timeout', 5);
        $this->localGateway = $localGateway ?? new LocalGatewayProcess;
    }

    protected function http(?int $timeout = null): PendingRequest
    {
        $timeout ??= $this->timeout;

        return Http::baseUrl($this->baseUrl)
            ->withHeaders(['X-Api-Key' => $this->apiKey])
            ->connectTimeout(max(1, min(3, $timeout)))
            ->timeout($timeout)
            ->acceptJson();
    }

    private function resolveSession(?string $session): string
    {
        return $session !== null && $session !== '' ? $session : $this->session;
    }

    /**
     * Jalankan request HTTP ke WAHA; bila gagal terhubung ke localhost, nyalakan wa-gateway lokal lalu ulangi sekali.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withAutoStart(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ConnectionException $e) {
            if ($this->localGateway->ensureRunning($this->baseUrl)) {
                return $callback();
            }

            throw $e;
        }
    }

    public function status(?string $session = null): array
    {
        $targetSession = $this->resolveSession($session);

        try {
            $response = $this->withAutoStart(
                fn () => $this->http($this->statusTimeout)->get('api/sessions/'.urlencode($targetSession)),
            );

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

    public function qr(?string $session = null): ?string
    {
        $targetSession = $this->resolveSession($session);

        try {
            $response = $this->withAutoStart(
                fn () => $this->http($this->statusTimeout)
                    ->withHeaders(['Accept' => 'image/png'])
                    ->get('api/'.urlencode($targetSession).'/auth/qr'),
            );

            $contentType = (string) $response->header('Content-Type');

            if ($response->successful() && str_contains($contentType, 'image')) {
                return 'data:'.$contentType.';base64,'.base64_encode($response->body());
            }

            return null;
        } catch (Throwable $e) {
            Log::warning('WAHA qr error', ['session' => $targetSession, 'error' => $e->getMessage()]);

            return null;
        }
    }

    public function start(?string $session = null): array
    {
        $targetSession = $this->resolveSession($session);

        try {
            $existing = $this->withAutoStart(
                fn () => $this->http($this->statusTimeout)->get('api/sessions/'.urlencode($targetSession)),
            );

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
                    'name' => $targetSession,
                ]);
            } else {
                $response = $this->http()->post('api/sessions/'.urlencode($targetSession).'/start');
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

    public function logout(?string $session = null): array
    {
        $targetSession = $this->resolveSession($session);

        try {
            $response = $this->withAutoStart(
                fn () => $this->http()->post('api/sessions/'.urlencode($targetSession).'/logout'),
            );

            if ($response->successful() || $response->status() === 404) {
                return ['ok' => true, 'message' => 'Sesi berhasil di-logout.'];
            }

            return ['ok' => false, 'message' => 'Gagal logout: HTTP '.$response->status()];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Tidak dapat terhubung ke WAHA: '.$e->getMessage()];
        }
    }

    public function send(string $phone, string $message, ?string $session = null): SendResult
    {
        $targetSession = $this->resolveSession($session);

        if (! PhoneNumber::isJid($phone)) {
            $phone = PhoneNumber::normalize($phone) ?? $phone;
        }

        try {
            $response = $this->withAutoStart(
                fn () => $this->http()->post('api/sendText', [
                    'session' => $targetSession,
                    'chatId' => PhoneNumber::toChatId($phone),
                    'text' => $message,
                ]),
            );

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

    public function contacts(?string $session = null): array
    {
        $targetSession = $this->resolveSession($session);

        try {
            $response = $this->withAutoStart(
                fn () => $this->http()->get('api/'.urlencode($targetSession).'/contacts'),
            );

            if (! $response->successful()) {
                return [];
            }

            $items = $response->json();

            if (! is_array($items)) {
                return [];
            }

            $contacts = [];

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $phone = (string) ($item['phone'] ?? '');

                if ($phone === '') {
                    continue;
                }

                $name = isset($item['name']) && is_string($item['name']) && trim($item['name']) !== ''
                    ? trim($item['name'])
                    : null;

                $contacts[] = [
                    'id' => (string) ($item['id'] ?? $phone.'@s.whatsapp.net'),
                    'phone' => $phone,
                    'name' => $name,
                ];
            }

            return $contacts;
        } catch (Throwable $e) {
            Log::warning('WAHA contacts error', ['session' => $targetSession, 'error' => $e->getMessage()]);

            return [];
        }
    }

    public function groups(?string $session = null): array
    {
        $targetSession = $this->resolveSession($session);

        try {
            $response = $this->withAutoStart(
                fn () => $this->http()->get('api/'.urlencode($targetSession).'/groups'),
            );

            if (! $response->successful()) {
                return [];
            }

            $items = $response->json();

            if (! is_array($items)) {
                return [];
            }

            $groups = [];

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $id = trim((string) ($item['id'] ?? ''));

                if ($id === '' || ! str_ends_with($id, '@g.us')) {
                    continue;
                }

                $subject = trim((string) ($item['subject'] ?? $item['name'] ?? ''));

                $groups[] = [
                    'id' => $id,
                    'subject' => $subject !== '' ? $subject : 'Grup Tanpa Nama',
                    'size' => (int) ($item['size'] ?? 0),
                ];
            }

            return $groups;
        } catch (Throwable $e) {
            Log::warning('WAHA groups error', ['session' => $targetSession, 'error' => $e->getMessage()]);

            return [];
        }
    }
}
