<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\RouterFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Perangkat MikroTik milik satu mitra.
 *
 * Kredensial API disimpan dengan cast "encrypted" sehingga nilai di database
 * tidak pernah berupa teks biasa, dan atribut password tidak pernah ikut
 * terserialisasi (lihat $hidden).
 */
class Router extends Model
{
    /** @use HasFactory<RouterFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const SYNC_SUCCESS = 'success';

    public const SYNC_FAILED = 'failed';

    public const DEFAULT_API_PORT = 8728;

    public const DEFAULT_API_SSL_PORT = 8729;

    protected $fillable = [
        'tenant_id',
        'name',
        'host',
        'api_port',
        'username',
        'password',
        'use_ssl',
        'is_active',
        'last_synced_at',
        'last_sync_status',
        'last_sync_message',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'api_port' => 'integer',
            'use_ssl' => 'boolean',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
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

    /**
     * Port efektif: 8728 untuk API biasa, 8729 untuk api-ssl.
     */
    public function effectivePort(): int
    {
        if ($this->api_port !== null && $this->api_port > 0) {
            return (int) $this->api_port;
        }

        return $this->use_ssl ? self::DEFAULT_API_SSL_PORT : self::DEFAULT_API_PORT;
    }

    public function endpointLabel(): string
    {
        return $this->host.':'.$this->effectivePort().($this->use_ssl ? ' (SSL)' : '');
    }

    public function markSynced(string $message = ''): void
    {
        $this->forceFill([
            'last_synced_at' => now(),
            'last_sync_status' => self::SYNC_SUCCESS,
            'last_sync_message' => $message,
        ])->saveQuietly();
    }

    public function markSyncFailed(string $message): void
    {
        $this->forceFill([
            'last_synced_at' => now(),
            'last_sync_status' => self::SYNC_FAILED,
            'last_sync_message' => $message,
        ])->saveQuietly();
    }
}
