<?php

namespace App\Models;

use App\Support\PhoneNumber;
use Database\Factories\WhatsAppDeviceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class WhatsAppDevice extends Model
{
    /** @use HasFactory<WhatsAppDeviceFactory> */
    use HasFactory;

    protected $table = 'whatsapp_devices';

    protected $fillable = [
        'name',
        'session_name',
        'phone',
        'is_active',
        'last_used_at',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class, 'whatsapp_device_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class, 'whatsapp_device_id');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(WhatsAppGroup::class, 'whatsapp_device_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function getFormattedPhoneAttribute(): ?string
    {
        if ($this->phone === null || $this->phone === '') {
            return null;
        }

        return PhoneNumber::format($this->phone);
    }

    /**
     * Pastikan setidaknya terdapat perangkat utama (default) bila tabel masih kosong.
     */
    public static function ensureDefault(): self
    {
        $existing = self::orderBy('id')->first();

        if ($existing !== null) {
            return $existing;
        }

        $defaultSession = (string) config('wa.waha.session', 'default');

        return self::firstOrCreate(
            ['session_name' => $defaultSession !== '' ? $defaultSession : 'default'],
            [
                'name' => 'Perangkat Utama',
                'is_active' => true,
            ],
        );
    }

    /**
     * Ambil seluruh perangkat terdaftar (otomatis membuat perangkat utama bila kosong).
     *
     * @return Collection<int, self>
     */
    public static function allEnsuringDefault(): Collection
    {
        self::ensureDefault();

        return self::orderBy('id')->get();
    }

    /**
     * Buat nama sesi unik berbasis nama perangkat.
     */
    public static function generateUniqueSessionName(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'perangkat';
        }

        $base = substr($base, 0, 40);
        $candidate = $base;
        $suffix = 2;

        while (self::where('session_name', $candidate)->exists()) {
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Ekstrak nomor telepon dari payload status gateway bila tersedia (contoh: "6281234:12@s.whatsapp.net").
     *
     * @param  array<string, mixed>  $rawStatus
     */
    public function syncPhoneFromGateway(array $rawStatus): void
    {
        $rawJid = (string) ($rawStatus['me']['id'] ?? '');

        if ($rawJid === '') {
            return;
        }

        $beforeDomain = explode('@', $rawJid)[0] ?? '';
        $digitsOnly = explode(':', $beforeDomain)[0] ?? '';
        $normalized = PhoneNumber::normalize($digitsOnly) ?? preg_replace('/\D+/', '', $digitsOnly);

        if ($normalized !== null && $normalized !== '' && $this->phone !== $normalized) {
            $this->phone = $normalized;
            $this->save();
        }
    }
}
