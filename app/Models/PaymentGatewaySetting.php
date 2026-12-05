<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kredensial payment gateway milik PLATFORM (Super Admin).
 *
 * Bukan per mitra: seluruh dana QRIS/VA masuk ke rekening Super Admin, lalu
 * disalurkan ke admin mitra melalui klaim (lihat model Settlement).
 *
 * Nilai kredensial disimpan terenkripsi dan tidak pernah ikut terserialisasi.
 */
class PaymentGatewaySetting extends Model
{
    protected $fillable = [
        'provider',
        'display_name',
        'server_key',
        'client_key',
        'secret_key',
        'callback_token',
        'is_production',
        'is_active',
        'updated_by',
        'last_tested_at',
        'last_test_status',
        'last_test_message',
    ];

    protected $hidden = [
        'server_key',
        'client_key',
        'secret_key',
        'callback_token',
    ];

    protected function casts(): array
    {
        return [
            'server_key' => 'encrypted',
            'client_key' => 'encrypted',
            'secret_key' => 'encrypted',
            'callback_token' => 'encrypted',
            'is_production' => 'boolean',
            'is_active' => 'boolean',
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

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Kredensial lengkap untuk provider ini?
     */
    public function isConfigured(): bool
    {
        return match ($this->provider) {
            Payment::PROVIDER_MIDTRANS => filled($this->server_key),
            Payment::PROVIDER_XENDIT => filled($this->secret_key) && filled($this->callback_token),
            default => false,
        };
    }

    /**
     * Label aman untuk kredensial (hanya 4 karakter terakhir) agar UI dapat
     * menampilkan status terisi tanpa membocorkan nilai aslinya.
     */
    public function masked(string $column): ?string
    {
        $value = (string) ($this->getAttribute($column) ?? '');

        if ($value === '') {
            return null;
        }

        $tail = substr($value, -4);

        return str_repeat('•', 8).$tail;
    }

    /**
     * URL webhook yang harus didaftarkan di dashboard gateway.
     */
    public function webhookUrl(): string
    {
        return url('/api/webhooks/'.$this->provider);
    }

    public function statusLabel(): string
    {
        if (! $this->isConfigured()) {
            return 'Belum dikonfigurasi';
        }

        return $this->is_active ? 'Aktif' : 'Nonaktif';
    }

    /**
     * Daftar provider yang didukung beserta labelnya.
     *
     * @return array<string, string>
     */
    public static function providers(): array
    {
        return [
            Payment::PROVIDER_MIDTRANS => 'Midtrans',
            Payment::PROVIDER_XENDIT => 'Xendit',
        ];
    }
}
