<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Master data pelanggan internet milik satu mitra.
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    /** Sumber data pada perangkat MikroTik. */
    public const SERVICE_PPP = 'ppp';

    public const SERVICE_HOTSPOT = 'hotspot';

    public const SERVICE_DHCP = 'dhcp';

    /**
     * Label sumber data; dipakai pada checkbox impor, filter, dan badge.
     *
     * @var array<string, string>
     */
    public const SERVICE_TYPES = [
        self::SERVICE_PPP => 'PPP (PPPoE)',
        self::SERVICE_HOTSPOT => 'Hotspot',
        self::SERVICE_DHCP => 'DHCP',
    ];

    /** Endpoint RouterOS untuk setiap sumber data. */
    public const SERVICE_ENDPOINTS = [
        self::SERVICE_PPP => '/ppp/secret/print',
        self::SERVICE_HOTSPOT => '/ip/hotspot/user/print',
        self::SERVICE_DHCP => '/ip/dhcp-server/lease/print',
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_ISOLATED = 'isolated';

    public const STATUS_STOPPED = 'stopped';

    /**
     * @var array<string, string>
     */
    public const STATUSES = [
        self::STATUS_ACTIVE => 'Aktif',
        self::STATUS_INACTIVE => 'Nonaktif',
        self::STATUS_ISOLATED => 'Terisolir',
        self::STATUS_STOPPED => 'Berhenti',
    ];

    protected $fillable = [
        'tenant_id',
        'router_id',
        'internet_number',
        'name',
        'whatsapp',
        'package_name',
        'monthly_fee',
        'status',
        'mikrotik_service_type',
        'mikrotik_username',
        'mikrotik_profile',
        'mikrotik_id',
        'ip_address',
        'mac_address',
        'address',
        'notes',
        'installed_at',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'monthly_fee' => 'decimal:2',
            'installed_at' => 'datetime',
            'imported_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $customer): void {
            $customer->internet_number = trim((string) $customer->internet_number);

            if ($customer->mikrotik_username === null || $customer->mikrotik_username === '') {
                $customer->mikrotik_username = $customer->internet_number;
            }

            if ($customer->whatsapp !== null) {
                $customer->whatsapp = static::normalizeWhatsapp($customer->whatsapp);
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, $this->getTenantColumnName());
    }

    /**
     * @return BelongsTo<Router, $this>
     */
    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeServiceType(Builder $query, string $serviceType): Builder
    {
        return $query->where('mikrotik_service_type', $serviceType);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? Str::headline((string) $this->status);
    }

    public function serviceTypeLabel(): string
    {
        return self::SERVICE_TYPES[$this->mikrotik_service_type]
            ?? Str::headline((string) $this->mikrotik_service_type);
    }

    public function initials(): string
    {
        return Str::upper(Str::substr(trim((string) $this->name), 0, 2));
    }

    /**
     * Format WhatsApp ke bentuk 08xxxxxxxxxx agar konsisten di seluruh aplikasi.
     */
    public static function normalizeWhatsapp(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }
}
