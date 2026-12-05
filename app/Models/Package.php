<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\PackageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Paket internet (daftar harga) milik satu mitra.
 *
 * `monthly_fee` pada paket menjadi sumber harga: saat paket diterapkan ke
 * pelanggan, `customers.monthly_fee` dan `customers.package_name` disalin dari
 * paket sehingga tagihan bulanan otomatis memakai harga yang benar.
 */
class Package extends Model
{
    /** @use HasFactory<PackageFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'code',
        'mikrotik_profile',
        'speed',
        'monthly_fee',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'monthly_fee' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, $this->getTenantColumnName());
    }

    /**
     * Pelanggan yang memakai paket ini.
     *
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isActive(): bool
    {
        return $this->is_active === true;
    }

    public function statusLabel(): string
    {
        return $this->isActive() ? 'Aktif' : 'Nonaktif';
    }

    /**
     * Label lengkap: "10 Mbps — Rp 150.000".
     */
    public function label(): string
    {
        $parts = array_filter([
            $this->name,
            $this->speed,
            'Rp '.number_format((float) $this->monthly_fee, 0, ',', '.'),
        ]);

        return implode(' · ', $parts);
    }

    public function priceLabel(): string
    {
        return 'Rp '.number_format((float) $this->monthly_fee, 0, ',', '.');
    }

    /**
     * Nama profil RouterOS yang dipakai untuk pencocokan otomatis saat impor.
     */
    public function profileKey(): ?string
    {
        $profile = $this->mikrotik_profile ?: $this->code ?: $this->name;

        return $profile === null ? null : Str::lower(trim((string) $profile));
    }

    public function initials(): string
    {
        return Str::upper(Str::substr(trim((string) $this->name), 0, 2));
    }
}
