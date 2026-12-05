<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Catatan kas masuk untuk sebuah tagihan.
 *
 * Tiga metode:
 *  - cash            : diterima tunai oleh petugas/admin
 *  - manual_transfer : transfer bank, bukti diunggah, diverifikasi admin
 *  - payment_gateway : QRIS / Virtual Account via Midtrans atau Xendit
 *
 * Pembayaran manual langsung berstatus `paid`. Pembayaran gateway dimulai dari
 * `pending` lalu berubah menjadi `paid` saat webhook settlement diterima.
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const METHOD_CASH = 'cash';

    public const METHOD_TRANSFER = 'manual_transfer';

    public const METHOD_GATEWAY = 'payment_gateway';

    /**
     * @var array<string, string>
     */
    public const METHODS = [
        self::METHOD_CASH => 'Tunai',
        self::METHOD_TRANSFER => 'Transfer Manual',
        self::METHOD_GATEWAY => 'Payment Gateway',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REFUNDED = 'refunded';

    /**
     * @var array<string, string>
     */
    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu',
        self::STATUS_PAID => 'Berhasil',
        self::STATUS_FAILED => 'Gagal',
        self::STATUS_EXPIRED => 'Kedaluwarsa',
        self::STATUS_REFUNDED => 'Dikembalikan',
    ];

    /**
     * Kanal pembayaran yang didukung untuk payment gateway.
     *
     * @var array<string, string>
     */
    public const CHANNELS = [
        'qris' => 'QRIS',
        'va_bca' => 'Virtual Account BCA',
        'va_bni' => 'Virtual Account BNI',
        'va_bri' => 'Virtual Account BRI',
        'va_mandiri' => 'Virtual Account Mandiri',
        'va_permata' => 'Virtual Account Permata',
    ];

    public const PROVIDER_MIDTRANS = 'midtrans';

    public const PROVIDER_XENDIT = 'xendit';

    protected $fillable = [
        'tenant_id',
        'invoice_id',
        'customer_id',
        'payment_number',
        'method',
        'channel',
        'provider',
        'amount',
        'status',
        'settlement_id',
        'proof_path',
        'collected_by',
        'collected_at',
        'paid_at',
        'external_id',
        'external_reference',
        'va_number',
        'qr_string',
        'payment_url',
        'expires_at',
        'notes',
        'gateway_payload',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'collected_at' => 'datetime',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'gateway_payload' => 'array',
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
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Petugas / Admin yang mencatat pembayaran.
     *
     * @return BelongsTo<User, $this>
     */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    /**
     * Klaim (settlement) yang menaungi pembayaran gateway ini.
     *
     * @return BelongsTo<Settlement, $this>
     */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Scope
    |--------------------------------------------------------------------------
    */

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PAID);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeGateway(Builder $query): Builder
    {
        return $query->where('method', self::METHOD_GATEWAY);
    }

    public function scopeMethod(Builder $query, string $method): Builder
    {
        return $query->where('method', $method);
    }

    /**
     * Pembayaran yang boleh masuk klaim ke Super Admin:
     * hanya pembayaran GATEWAY yang sudah lunas dan belum diklaim.
     *
     * Pembayaran tunai/transfer manual dikecualikan karena uangnya sudah
     * diterima langsung oleh admin mitra.
     */
    public function scopeClaimable(Builder $query): Builder
    {
        return $query
            ->where('method', self::METHOD_GATEWAY)
            ->where('status', self::STATUS_PAID)
            ->whereNull('settlement_id');
    }

    /**
     * Pembayaran gateway lunas yang sudah masuk sebuah klaim.
     */
    public function scopeClaimed(Builder $query): Builder
    {
        return $query
            ->where('method', self::METHOD_GATEWAY)
            ->where('status', self::STATUS_PAID)
            ->whereNotNull('settlement_id');
    }

    /**
     * Batasi ke bulan tertentu berdasarkan tanggal uang masuk (`paid_at`).
     */
    public function scopePaidInMonth(Builder $query, int $year, int $month): Builder
    {
        return $query
            ->whereYear('paid_at', $year)
            ->whereMonth('paid_at', $month);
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

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isGateway(): bool
    {
        return $this->method === self::METHOD_GATEWAY;
    }

    /**
     * Uang pembayaran ini masuk ke rekening Super Admin?
     */
    public function isPlatformFunded(): bool
    {
        return $this->isGateway();
    }

    /**
     * Apakah pembayaran ini boleh/masih perlu diklaim ke Super Admin?
     */
    public function isClaimable(): bool
    {
        return $this->isGateway()
            && $this->status === self::STATUS_PAID
            && $this->settlement_id === null;
    }

    /**
     * Sudah masuk klaim?
     */
    public function isClaimed(): bool
    {
        return $this->isGateway()
            && $this->status === self::STATUS_PAID
            && $this->settlement_id !== null;
    }

    public function isExpired(): bool
    {
        return $this->isPending()
            && $this->expires_at !== null
            && $this->expires_at->isPast();
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? Str::headline((string) $this->method);
    }

    public function statusLabel(): string
    {
        if ($this->isExpired()) {
            return self::STATUSES[self::STATUS_EXPIRED];
        }

        return self::STATUSES[$this->status] ?? Str::headline((string) $this->status);
    }

    public function channelLabel(): string
    {
        if ($this->channel === null) {
            return $this->methodLabel();
        }

        return self::CHANNELS[$this->channel] ?? Str::upper((string) $this->channel);
    }

    /**
     * Instruksi pembayaran singkat untuk ditampilkan pada UI / mobile.
     */
    public function instruction(): ?string
    {
        if ($this->channel === 'qris' && $this->qr_string !== null) {
            return 'Pindai kode QRIS menggunakan aplikasi bank atau e-wallet.';
        }

        if ($this->va_number !== null) {
            return 'Transfer ke nomor Virtual Account '.$this->va_number.'.';
        }

        if ($this->payment_url !== null) {
            return 'Selesaikan pembayaran melalui tautan gateway.';
        }

        return null;
    }

    /**
     * Nomor pembayaran: PAY/{YYYYMM}/{kode mitra}/{urut 4 digit}.
     */
    public static function generateNumber(Tenant $tenant, int $year, int $month, ?int $sequence = null): string
    {
        $sequence ??= static::nextSequence($tenant, $year, $month);

        return sprintf('PAY/%04d%02d/%s/%04d', $year, $month, $tenant->code, $sequence);
    }

    public static function nextSequence(Tenant $tenant, int $year, int $month): int
    {
        $prefix = sprintf('PAY/%04d%02d/%s/', $year, $month, $tenant->code);

        $last = static::query()
            ->forTenant($tenant)
            ->withTrashed()
            ->where('payment_number', 'like', $prefix.'%')
            ->pluck('payment_number')
            ->map(fn (string $number): int => (int) substr($number, -4))
            ->max() ?? 0;

        return $last + 1;
    }
}
