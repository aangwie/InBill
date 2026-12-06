<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Pengaturan gateway WhatsApp tingkat PLATFORM.
 *
 * Hanya Super Admin yang boleh mengubah base URL & API key. Seluruh sesi
 * WhatsApp mitra memakai gateway yang sama, tetapi sesinya terpisah.
 */
class WhatsAppPlatformSetting extends Model
{
    /**
     * Eloquent akan menebak `whats_app_platform_settings`; nama tabel sengaja
     * ditulis eksplisit agar konsisten dengan migrasi.
     */
    protected $table = 'whatsapp_platform_settings';

    protected $fillable = [
        'base_url',
        'api_key',
        'webhook_token',
        'default_country_code',
        'is_active',
        'timeout',
        'updated_by',
        'last_tested_at',
        'last_test_status',
        'last_test_message',
    ];

    protected $hidden = [
        'api_key',
        'webhook_token',
    ];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'is_active' => 'boolean',
            'timeout' => 'integer',
            'last_tested_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Baris tunggal pengaturan platform (dibuat otomatis bila belum ada).
     *
     * Base URL diisi dari `config('services.whatsapp.base_url')` sehingga
     * gateway produksi (gateway.billnesia.com) langsung terpakai tanpa perlu
     * mengetik ulang. Bila URL tersebut tersedia, gateway langsung aktif agar
     * admin mitra dapat scan QR tanpa langkah tambahan; Super Admin tetap bisa
     * menonaktifkannya lewat halaman Platform → WhatsApp Gateway.
     */
    public static function singleton(): self
    {
        $defaultBaseUrl = config('services.whatsapp.base_url');

        return static::query()->firstOrCreate([], [
            'base_url' => $defaultBaseUrl,
            'api_key' => config('services.whatsapp.api_key') ?: null,
            'default_country_code' => (string) (config('services.whatsapp.country_code') ?: '62'),
            'is_active' => filled($defaultBaseUrl),
            'timeout' => (int) (config('services.whatsapp.timeout') ?: 20),
        ]);
    }

    /**
     * Gateway dianggap terkonfigurasi bila base URL tersimpan **atau** tersedia
     * default dari `config('services.whatsapp.base_url')` — sehingga instalasi
     * baru langsung mengenal gateway produksi tanpa mengetik ulang.
     */
    public function isConfigured(): bool
    {
        return filled($this->base_url) || filled(config('services.whatsapp.base_url'));
    }

    /**
     * Gateway siap dipakai (aktif + base URL tersedia).
     */
    public function isReady(): bool
    {
        return $this->is_active === true && $this->isConfigured();
    }

    /**
     * Base URL efektif tanpa garis miring di akhir.
     *
     * Nilai tersimpan diutamakan; bila kosong, dipakai default dari konfigurasi.
     */
    public function normalizedBaseUrl(): ?string
    {
        $base = $this->base_url ?: config('services.whatsapp.base_url');

        if (blank($base)) {
            return null;
        }

        return rtrim((string) $base, '/');
    }

    public function maskedApiKey(): ?string
    {
        $value = (string) ($this->api_key ?? '');

        if ($value === '') {
            return null;
        }

        return str_repeat('•', 8).substr($value, -4);
    }

    public function statusLabel(): string
    {
        if (! $this->isConfigured()) {
            return 'Belum dikonfigurasi';
        }

        return $this->is_active ? 'Aktif' : 'Nonaktif';
    }

    /**
     * Normalisasi nomor telepon ke format internasional tanpa "+".
     */
    public function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        $code = ltrim((string) $this->default_country_code, '+') ?: '62';

        if (str_starts_with($digits, '0')) {
            return $code.substr($digits, 1);
        }

        if (str_starts_with($digits, $code)) {
            return $digits;
        }

        if (Str::startsWith($digits, '8')) {
            return $code.$digits;
        }

        return $digits;
    }
}
