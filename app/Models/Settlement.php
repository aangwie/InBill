<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\SettlementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Klaim Admin mitra kepada Super Admin.
 *
 * Dana pembayaran GATEWAY masuk ke rekening Super Admin (bukan rekening
 * mitra), sehingga Super Admin berutang kepada mitra sebesar total pembayaran
 * gateway lunas pada bulan yang diklaim. Pembayaran manual (tunai/transfer)
 * uangnya langsung diterima mitra, jadi TIDAK pernah masuk klaim.
 */
class Settlement extends Model
{
    /** @use HasFactory<SettlementFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PAID = 'paid';

    public const STATUS_REJECTED = 'rejected';

    /**
     * @var array<string, string>
     */
    public const STATUSES = [
        self::STATUS_SUBMITTED => 'Diajukan',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_PAID => 'Sudah Ditransfer',
        self::STATUS_REJECTED => 'Ditolak',
    ];

    protected $fillable = [
        'tenant_id',
        'claim_number',
        'period_month',
        'period_year',
        'claimed_amount',
        'payment_count',
        'status',
        'requested_by',
        'requested_at',
        'reviewed_by',
        'reviewed_at',
        'paid_at',
        'transfer_reference',
        'proof_path',
        'notes',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'period_month' => 'integer',
            'period_year' => 'integer',
            'claimed_amount' => 'decimal:2',
            'payment_count' => 'integer',
            'requested_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relasi
    |--------------------------------------------------------------------------
    */

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, $this->getTenantColumnName());
    }

    /**
     * Pembayaran gateway yang termasuk dalam klaim ini.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Scope
    |--------------------------------------------------------------------------
    */

    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    /**
     * Klaim yang masih berjalan (belum ditolak & belum dibayar).
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_SUBMITTED, self::STATUS_APPROVED]);
    }

    public function scopePeriod(Builder $query, int $year, int $month): Builder
    {
        return $query->where('period_year', $year)->where('period_month', $month);
    }

    /*
    |--------------------------------------------------------------------------
    | Turunan nilai
    |--------------------------------------------------------------------------
    */

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_APPROVED], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? Str::headline((string) $this->status);
    }

    public function periodLabel(): string
    {
        return (Invoice::MONTHS[$this->period_month] ?? $this->period_month).' '.$this->period_year;
    }

    public function periodKey(): string
    {
        return sprintf('%04d-%02d', $this->period_year, $this->period_month);
    }

    /**
     * Nomor klaim: CLM/{YYYYMM}/{kode mitra}/{urut 4 digit}.
     */
    public static function generateNumber(Tenant $tenant, int $year, int $month, ?int $sequence = null): string
    {
        $sequence ??= static::nextSequence($tenant, $year, $month);

        return sprintf('CLM/%04d%02d/%s/%04d', $year, $month, $tenant->code, $sequence);
    }

    public static function nextSequence(Tenant $tenant, int $year, int $month): int
    {
        $prefix = sprintf('CLM/%04d%02d/%s/', $year, $month, $tenant->code);

        $last = static::query()
            ->forTenant($tenant)
            ->withTrashed()
            ->where('claim_number', 'like', $prefix.'%')
            ->pluck('claim_number')
            ->map(fn (string $number): int => (int) substr($number, -4))
            ->max() ?? 0;

        return $last + 1;
    }
}
