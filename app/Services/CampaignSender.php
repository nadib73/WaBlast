<?php

namespace App\Services;

use App\Contracts\WhatsAppGateway;
use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\WhatsAppDevice;
use App\Services\WhatsApp\SendResult;
use Illuminate\Database\Eloquent\Collection;

class CampaignSender
{
    public function __construct(private readonly WhatsAppGateway $gateway) {}

    /**
     * Kirim satu penerima berikutnya dari sebuah antrean pesan.
     *
     * Jeda antar pesan dijaga di server lewat kolom next_send_at, sehingga
     * membuka beberapa tab sekaligus tidak mempercepat pengiriman.
     *
     * @return array<string, mixed>
     */
    public function sendNext(Campaign $campaign): array
    {
        $campaign->refresh();

        if ($campaign->status !== CampaignStatus::Running) {
            return $this->state($campaign, 'not_running');
        }

        $limit = (int) config('wa.daily_limit', 100);

        if ($limit > 0) {
            $sentToday = CampaignRecipient::where('status', RecipientStatus::Sent->value)
                ->where('sent_at', '>=', now()->startOfDay())
                ->count();

            if ($sentToday >= $limit) {
                $campaign->pauseBecause("Batas harian tercapai ({$sentToday}/{$limit}). Lanjutkan besok.");

                return array_merge($this->state($campaign, 'limit_reached'), [
                    'sent_today' => $sentToday,
                    'daily_limit' => $limit,
                ]);
            }
        }

        if ($campaign->next_send_at !== null && $campaign->next_send_at->isFuture()) {
            $remainingMs = (int) ceil(now()->diffInMilliseconds($campaign->next_send_at, true));

            return $this->state($campaign, 'cooldown', max(1000, $remainingMs));
        }

        CampaignRecipient::where('campaign_id', $campaign->id)
            ->where('status', RecipientStatus::Sending->value)
            ->where('updated_at', '<', now()->subMinutes(2))
            ->update([
                'status' => RecipientStatus::Failed->value,
                'error' => 'Timeout: proses pengiriman sebelumnya terhenti.',
            ]);

        $recipient = $campaign->recipients()
            ->where('status', RecipientStatus::Pending->value)
            ->orderBy('id')
            ->first();

        if (! $recipient) {
            $campaign->refreshCounters();

            $stillActive = $campaign->recipients()
                ->whereIn('status', [RecipientStatus::Pending->value, RecipientStatus::Sending->value])
                ->exists();

            if ($stillActive) {
                return $this->state($campaign, 'waiting');
            }

            if (! $campaign->status->isFinished()) {
                $campaign->status = CampaignStatus::Completed;
                $campaign->finished_at = now();
                $campaign->save();
            }

            return $this->state($campaign, 'done');
        }

        $candidates = $this->candidateDevices($campaign);

        if ($candidates->isEmpty()) {
            $campaign->pauseBecause('Tidak ada perangkat WhatsApp yang diaktifkan. Aktifkan minimal satu perangkat di menu Perangkat WA.');

            return $this->state($campaign, 'disconnected');
        }

        $recipient->status = RecipientStatus::Sending;
        $recipient->attempts = $recipient->attempts + 1;
        $recipient->save();

        $usedDevice = null;
        $result = null;
        $lastError = null;

        foreach ($candidates as $device) {
            $attemptResult = $this->sendViaDevice($device, $recipient->phone, $recipient->message);

            if ($attemptResult->ok) {
                $usedDevice = $device;
                $result = $attemptResult;

                break;
            }

            $deviceStatus = $this->statusOfDevice($device);

            if ($deviceStatus['connected']) {
                // Perangkat terhubung tetapi nomor tujuan gagal (misal tidak terdaftar di WA)
                $usedDevice = $device;
                $result = $attemptResult;

                break;
            }

            // Perangkat ini terputus; coba perangkat aktif berikutnya dalam antrean rotasi
            $lastError = $attemptResult->error;
        }

        if ($usedDevice === null || $result === null) {
            $recipient->status = RecipientStatus::Pending;
            $recipient->save();

            $campaign->pauseBecause('WhatsApp terputus: '.($lastError ?? 'sesi tidak aktif').'. Hubungkan ulang lalu klik Lanjutkan.');

            return array_merge($this->state($campaign, 'disconnected'), [
                'error' => $lastError,
            ]);
        }

        $usedDevice->last_used_at = now();
        $usedDevice->save();

        $recipient->whatsapp_device_id = $usedDevice->id;

        if ($result->ok) {
            $recipient->status = RecipientStatus::Sent;
            $recipient->sent_at = now();
            $recipient->error = null;
        } else {
            $recipient->status = RecipientStatus::Failed;
            $recipient->error = $result->error ?? 'Gagal mengirim.';
        }

        $recipient->save();

        $nextDelayMs = $this->randomDelayMs($campaign);
        $campaign->next_send_at = now()->addMilliseconds($nextDelayMs);
        $campaign->refreshCounters();

        return array_merge(
            $this->state($campaign, $result->ok ? 'sent' : 'failed', $nextDelayMs),
            ['device_name' => $usedDevice->name],
        );
    }

    /**
     * Ambil daftar perangkat kandidat pengiriman sesuai konfigurasi pesan (spesifik atau rotasi Round-Robin).
     *
     * @return Collection<int, WhatsAppDevice>
     */
    private function candidateDevices(Campaign $campaign): Collection
    {
        if ($campaign->whatsapp_device_id !== null) {
            $specific = WhatsAppDevice::find($campaign->whatsapp_device_id);

            return $specific !== null
                ? new Collection([$specific])
                : new Collection;
        }

        WhatsAppDevice::ensureDefault();

        return WhatsAppDevice::active()
            ->orderByRaw('CASE WHEN last_used_at IS NULL THEN 0 ELSE 1 END ASC')
            ->orderBy('last_used_at')
            ->orderBy('id')
            ->get();
    }

    private function sendViaDevice(WhatsAppDevice $device, string $phone, string $message): SendResult
    {
        $defaultSession = (string) config('wa.waha.session', 'default');

        if ($device->session_name === $defaultSession) {
            return $this->gateway->send($phone, $message);
        }

        return $this->gateway->send($phone, $message, $device->session_name);
    }

    /**
     * @return array{connected: bool, status: string, needs_start: bool, raw: array<string, mixed>}
     */
    private function statusOfDevice(WhatsAppDevice $device): array
    {
        $defaultSession = (string) config('wa.waha.session', 'default');

        if ($device->session_name === $defaultSession) {
            return $this->gateway->status();
        }

        return $this->gateway->status($device->session_name);
    }

    private function randomDelayMs(Campaign $campaign): int
    {
        $delayMin = max(1, (int) $campaign->delay_min);
        $delayMax = max($delayMin, (int) $campaign->delay_max);

        return random_int($delayMin, $delayMax) * 1000;
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Campaign $campaign, string $state, ?int $nextDelayMs = null): array
    {
        $campaign->refresh();

        return [
            'state' => $state,
            'status' => $campaign->status->value,
            'status_label' => $campaign->status->label(),
            'paused_reason' => $campaign->paused_reason,
            'total' => $campaign->total_recipients,
            'sent' => $campaign->sent_count,
            'failed' => $campaign->failed_count,
            'processed' => $campaign->processedCount(),
            'progress' => $campaign->progressPercent(),
            'finished' => $campaign->status->isFinished(),
            'next_delay_ms' => $nextDelayMs ?? $this->randomDelayMs($campaign),
        ];
    }
}
