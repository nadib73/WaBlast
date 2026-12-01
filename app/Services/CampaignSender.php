<?php

namespace App\Services;

use App\Contracts\WhatsAppGateway;
use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;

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

        $recipient->status = RecipientStatus::Sending;
        $recipient->attempts = $recipient->attempts + 1;
        $recipient->save();

        $result = $this->gateway->send($recipient->phone, $recipient->message);

        if (! $result->ok && ! $this->gateway->status()['connected']) {
            $recipient->status = RecipientStatus::Pending;
            $recipient->save();

            $campaign->pauseBecause('WhatsApp terputus: '.($result->error ?? 'sesi tidak aktif').'. Hubungkan ulang lalu klik Lanjutkan.');

            return array_merge($this->state($campaign, 'disconnected'), [
                'error' => $result->error,
            ]);
        }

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

        return $this->state($campaign, $result->ok ? 'sent' : 'failed', $nextDelayMs);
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
