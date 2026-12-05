<?php

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Mitra ISP / RT-RW Net yang menjadi unit isolasi data (tenant).
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, SoftDeletes;

    public const TYPE_ISP = 'isp';

    public const TYPE_RT_RW_NET = 'rt_rw_net';

    public const TYPES = [
        self::TYPE_ISP => 'ISP',
        self::TYPE_RT_RW_NET => 'RT/RW Net',
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_TRIAL = 'trial';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'name',
        'slug',
        'code',
        'type',
        'owner_name',
        'phone',
        'email',
        'address',
        'logo_path',
        'subscription_plan',
        'customer_quota',
        'trial_ends_at',
        'subscription_ends_at',
        'is_active',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'customer_quota' => 'integer',
            'settings' => 'array',
            'trial_ends_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $tenant): void {
            $tenant->slug = $tenant->slug ?: static::generateUniqueSlug($tenant->name);
            $tenant->code = $tenant->code ?: static::generateUniqueCode();
        });
    }

    /**
     * Semua pengguna (admin & petugas) milik mitra ini.
     *
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function admins(): HasMany
    {
        return $this->users()->where('role', User::ROLE_ADMIN);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function petugas(): HasMany
    {
        return $this->users()->where('role', User::ROLE_PETUGAS);
    }

    public function isActive(): bool
    {
        return $this->is_active === true;
    }

    public function isOnTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isFuture();
    }

    public function hasActiveSubscription(): bool
    {
        return $this->subscription_ends_at === null || $this->subscription_ends_at->isFuture();
    }

    public function status(): string
    {
        if (! $this->isActive()) {
            return self::STATUS_INACTIVE;
        }

        if (! $this->hasActiveSubscription()) {
            return self::STATUS_EXPIRED;
        }

        return $this->isOnTrial() ? self::STATUS_TRIAL : self::STATUS_ACTIVE;
    }

    public function statusLabel(): string
    {
        return match ($this->status()) {
            self::STATUS_ACTIVE => 'Aktif',
            self::STATUS_TRIAL => 'Masa Uji',
            self::STATUS_EXPIRED => 'Langganan Berakhir',
            default => 'Nonaktif',
        };
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? Str::headline((string) $this->type);
    }

    public function initial(): string
    {
        return Str::upper(Str::substr($this->name, 0, 2));
    }

    /**
     * Gunakan slug pada URL admin (mis. /admin/tenants/netindo).
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /*
    |--------------------------------------------------------------------------
    | Konfigurasi Tagihan
    |--------------------------------------------------------------------------
    */

    /**
     * Tanggal jatuh tempo default bila mitra belum mengaturnya.
     */
    public const DEFAULT_BILLING_DUE_DAY = 1;

    /**
     * Tanggal jatuh tempo tagihan mitra (1..28).
     *
     * Disimpan pada kolom JSON `settings.billing_due_day`. Nilai di atas 28
     * dibatasi agar tidak bermasalah pada Februari.
     */
    public function billingDueDay(): int
    {
        $day = (int) data_get($this->settings, 'billing_due_day', self::DEFAULT_BILLING_DUE_DAY);

        if ($day < 1) {
            return self::DEFAULT_BILLING_DUE_DAY;
        }

        return min($day, 28);
    }

    /**
     * Tanggal jatuh tempo untuk periode tertentu, otomatis di-clamp ke akhir
     * bulan bila tanggalnya tidak ada (mis. 31 pada Februari).
     */
    public function billingDueDateFor(int $year, int $month): Carbon
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $day = min($this->billingDueDay(), $start->daysInMonth);

        return $start->copy()->day($day);
    }

    /**
     * Apakah tanggal ini adalah hari pembuatan tagihan mitra?
     *
     * Dipakai scheduler harian: hanya mitra yang tanggal jatuh temponya jatuh
     * pada hari ini yang dibuatkan tagihan.
     */
    public function shouldGenerateInvoicesOn(Carbon $date): bool
    {
        $target = min($this->billingDueDay(), $date->daysInMonth);

        return $date->day === $target;
    }

    /**
     * Tanggal jatuh tempo periode berjalan menurut mitra ini.
     */
    public function currentBillingDueDate(): Carbon
    {
        return $this->billingDueDateFor((int) now()->year, (int) now()->month);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    protected static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'mitra';
        $slug = $base;
        $counter = 1;

        while (static::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$counter);
        }

        return $slug;
    }

    protected static function generateUniqueCode(): string
    {
        $counter = (int) static::withTrashed()->max('id') + 1;
        $code = 'MTR-'.str_pad((string) $counter, 3, '0', STR_PAD_LEFT);

        while (static::withTrashed()->where('code', $code)->exists()) {
            $code = 'MTR-'.str_pad((string) (++$counter), 3, '0', STR_PAD_LEFT);
        }

        return $code;
    }
}
