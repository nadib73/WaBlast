<?php

namespace App\Models;

use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'message_template_id',
        'whatsapp_device_id',
        'message_body',
        'status',
        'paused_reason',
        'delay_min',
        'delay_max',
        'total_recipients',
        'sent_count',
        'failed_count',
        'scheduled_at',
        'next_send_at',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => CampaignStatus::class,
            'delay_min' => 'integer',
            'delay_max' => 'integer',
            'total_recipients' => 'integer',
            'sent_count' => 'integer',
            'failed_count' => 'integer',
            'scheduled_at' => 'datetime',
            'next_send_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(WhatsAppDevice::class, 'whatsapp_device_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function processedCount(): int
    {
        return $this->sent_count + $this->failed_count;
    }

    public function progressPercent(): int
    {
        if ($this->total_recipients <= 0) {
            return 0;
        }

        return (int) min(100, round($this->processedCount() / $this->total_recipients * 100));
    }

    /**
     * Jeda pengiriman pesan sambil mencatat alasannya agar bisa ditampilkan ke pengguna.
     */
    public function pauseBecause(string $reason): void
    {
        $this->status = CampaignStatus::Paused;
        $this->paused_reason = $reason;
        $this->save();
    }

    /**
     * Sinkronkan penghitung dari tabel penerima.
     */
    public function refreshCounters(): void
    {
        $counts = $this->recipients()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $this->sent_count = (int) ($counts[RecipientStatus::Sent->value] ?? 0);
        $this->failed_count = (int) ($counts[RecipientStatus::Failed->value] ?? 0)
            + (int) ($counts[RecipientStatus::Skipped->value] ?? 0);
        $this->total_recipients = $this->recipients()->count();

        if ($this->processedCount() >= $this->total_recipients && $this->total_recipients > 0) {
            $this->status = CampaignStatus::Completed;
            $this->finished_at ??= now();
        }

        $this->save();
    }
}
