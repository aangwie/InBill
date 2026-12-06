<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonInterface;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tagihan bulanan seorang pelanggan.
 *
 * Alur nominal:
 *   total_amount = base_amount (tagihan bulan ini) + arrears_amount (tunggakan lama)
 *
 * Tunggakan yang sudah diserap ke tagihan baru ditandai lewat
 * carried_into_invoice_id sehingga tidak dihitung dua kali (lihat scopeOutstanding).
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const STATUS_UNPAID = 'unpaid';

    public const STATUS_PAID = 'paid';

    public const STATUS_OVERDUE = 'overdue';

    /**
     * @var array<string, string>
     */
    public const STATUSES = [
        self::STATUS_UNPAID => 'Belum Bayar',
        self::STATUS_PAID => 'Lunas',
        self::STATUS_OVERDUE => 'Tunggakan',
    ];

    public const MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'invoice_number',
        'period_month',
        'period_year',
        'base_amount',
        'arrears_amount',
        'total_amount',
        'paid_amount',
        'status',
        'due_date',
        'issued_at',
        'paid_at',
        'overdue_at',
        'carried_into_invoice_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'period_month' => 'integer',
            'period_year' => 'integer',
            'base_amount' => 'decimal:2',
            'arrears_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'due_date' => 'date',
            'issued_at' => 'datetime',
            'paid_at' => 'datetime',
            'overdue_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $invoice): void {
            $invoice->base_amount = (float) ($invoice->base_amount ?? 0);
            $invoice->arrears_amount = (float) ($invoice->arrears_amount ?? 0);

            // total_amount selalu diturunkan dari komponennya agar konsisten.
            $invoice->total_amount = (float) $invoice->base_amount + (float) $invoice->arrears_amount;

            $invoice->issued_at ??= now();
        });

        static::saving(function (self $invoice): void {
            if (! $invoice->isDirty(['base_amount', 'arrears_amount'])) {
                return;
            }

            $invoice->total_amount = (float) $invoice->base_amount + (float) $invoice->arrears_amount;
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
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Invoice penyerap tunggakan invoice ini (bila sudah di-carried forward).
     *
     * @return BelongsTo<Invoice, $this>
     */
    public function carriedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'carried_into_invoice_id');
    }

    /**
     * Invoice-invoice lama yang tunggakannya diserap oleh invoice ini.
     *
     * @return HasMany<Invoice, $this>
     */
    public function carriedFrom()
    {
        return $this->hasMany(self::class, 'carried_into_invoice_id');
    }

    /**
     * Seluruh pembayaran (tunai, transfer, gateway) untuk invoice ini.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Scope
    |--------------------------------------------------------------------------
    */

    public function scopePeriod(Builder $query, int $year, int $month): Builder
    {
        return $query->where('period_year', $year)->where('period_month', $month);
    }

    /**
     * Periode yang lebih lama dari (year, month) yang diberikan.
     */
    public function scopeBeforePeriod(Builder $query, int $year, int $month): Builder
    {
        return $query->whereRaw('(period_year * 100 + period_month) < ?', [($year * 100) + $month]);
    }

    /**
     * Periode (year, month) atau setelahnya.
     */
    public function scopeFromPeriod(Builder $query, int $year, int $month): Builder
    {
        return $query->whereRaw('(period_year * 100 + period_month) >= ?', [($year * 100) + $month]);
    }

    /**
     * Belum lunas (unpaid maupun overdue).
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_UNPAID, self::STATUS_OVERDUE]);
    }

    /**
     * Tunggakan yang benar-benar masih harus ditagih.
     *
     * Invoice yang sudah diserap ke tagihan berikutnya dikecualikan agar
     * nominalnya tidak dihitung dua kali bersama invoice penyerapnya.
     */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->open()->whereNull('carried_into_invoice_id');
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PAID);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OVERDUE);
    }

    /*
    |--------------------------------------------------------------------------
    | Turunan nilai
    |--------------------------------------------------------------------------
    */

    /**
     * Sisa tagihan yang belum dibayar.
     */
    public function outstandingAmount(): float
    {
        return round(max(0, (float) $this->total_amount - (float) $this->paid_amount), 2);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_UNPAID, self::STATUS_OVERDUE], true);
    }

    /**
     * Status efektif: invoice unpaid yang sudah melewati jatuh tempo dianggap
     * overdue walaupun command penanda belum sempat berjalan.
     */
    public function effectiveStatus(): string
    {
        if ($this->status === self::STATUS_UNPAID
            && $this->due_date !== null
            && $this->due_date->isBefore(now()->startOfDay())) {
            return self::STATUS_OVERDUE;
        }

        return (string) $this->status;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->effectiveStatus()] ?? Str::headline((string) $this->status);
    }

    public function periodLabel(): string
    {
        return (self::MONTHS[$this->period_month] ?? $this->period_month).' '.$this->period_year;
    }

    public function periodKey(): string
    {
        return sprintf('%04d-%02d', $this->period_year, $this->period_month);
    }

    public function daysLate(): int
    {
        if ($this->isPaid() || $this->due_date === null) {
            return 0;
        }

        // diffInDays bernilai positif bila now() melewati due_date.
        return max(0, (int) $this->due_date->copy()->startOfDay()->diffInDays(now()->startOfDay()));
    }

    /*
    |--------------------------------------------------------------------------
    | Aksi status
    |--------------------------------------------------------------------------
    */

    /**
     * Tandai invoice lunas (dipakai modul pembayaran pada fase berikutnya).
     */
    public function markPaid(?float $amount = null, ?CarbonInterface $paidAt = null): self
    {
        return $this->applyPayment($amount ?? $this->outstandingAmount(), $paidAt);
    }

    /**
     * Terapkan pembayaran (boleh sebagian) ke invoice ini.
     *
     * Nominal yang masuk dijumlahkan ke `paid_amount`. Status baru berubah
     * menjadi `paid` setelah total terbayar menutup `total_amount`, sehingga
     * pembayaran parsial tidak membuat tagihan dianggap lunas.
     */
    public function applyPayment(float $amount, ?CarbonInterface $paidAt = null): self
    {
        $amount = round(max(0, $amount), 2);

        if ($amount <= 0) {
            return $this;
        }

        $total = round((float) $this->total_amount, 2);
        $newPaid = round((float) $this->paid_amount + $amount, 2);

        // Toleransi 1 sen untuk menghindari masalah pembulatan float.
        $fullyPaid = $newPaid + 0.001 >= $total;

        $this->forceFill([
            'paid_amount' => $fullyPaid ? $total : $newPaid,
            'status' => $fullyPaid ? self::STATUS_PAID : $this->status,
            'paid_at' => $fullyPaid ? ($paidAt ?? now()) : $this->paid_at,
            'overdue_at' => $fullyPaid ? null : $this->overdue_at,
        ])->save();

        if ($fullyPaid) {
            $this->settleCarriedInvoices();
        }

        return $this;
    }

    /**
     * Tunggakan lama yang diserap invoice ini ikut dianggap selesai, karena
     * nominalnya sudah termasuk pada total_amount.
     */
    protected function settleCarriedInvoices(): void
    {
        self::query()
            ->where('carried_into_invoice_id', $this->getKey())
            ->open()
            ->update([
                'status' => self::STATUS_PAID,
                'paid_at' => now(),
                'overdue_at' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * Ubah invoice unpaid menjadi overdue bila sudah melewati due_date.
     */
    public function markOverdue(): bool
    {
        if ($this->status !== self::STATUS_UNPAID || $this->due_date === null) {
            return false;
        }

        if (! $this->due_date->isBefore(now()->startOfDay())) {
            return false;
        }

        $this->forceFill([
            'status' => self::STATUS_OVERDUE,
            'overdue_at' => now(),
        ])->save();

        return true;
    }

    /**
     * Batalkan status lunas (salah klik) dan kembalikan tagihan ke belum bayar.
     *
     * Pembayaran diarsipkan (soft delete) agar jejak audit tetap ada, nominal
     * terbayar dinolkan, dan tagihan lama yang ikut lunas dibuka kembali.
     */
    public function revertToUnpaid(): self
    {
        return DB::transaction(function (): self {
            $this->payments()->get()->each(fn (Payment $payment) => $payment->delete());

            $this->forceFill([
                'paid_amount' => 0,
                'status' => $this->isPastDue() ? self::STATUS_OVERDUE : self::STATUS_UNPAID,
                'paid_at' => null,
                'overdue_at' => $this->isPastDue() ? now() : null,
            ])->save();

            // Tagihan lama yang tadinya ikut dianggap lunas harus dibuka lagi.
            self::query()
                ->where('carried_into_invoice_id', $this->getKey())
                ->where('status', self::STATUS_PAID)
                ->get()
                ->each(function (self $carried): void {
                    $carried->forceFill([
                        'status' => $carried->isPastDue() ? self::STATUS_OVERDUE : self::STATUS_UNPAID,
                        'paid_at' => null,
                        'overdue_at' => $carried->isPastDue() ? now() : null,
                    ])->save();
                });

            return $this;
        });
    }

    public function isPastDue(): bool
    {
        return $this->due_date !== null && $this->due_date->isBefore(now()->startOfDay());
    }

    /**
     * Nomor invoice: INV/{YYYYMM}/{kode mitra}/{urut 4 digit}.
     */
    public static function generateNumber(Tenant $tenant, int $year, int $month, ?int $sequence = null): string
    {
        return static::formatNumber($tenant, $year, $month, $sequence ?? static::nextSequence($tenant, $year, $month));
    }

    public static function formatNumber(Tenant $tenant, int $year, int $month, int $sequence): string
    {
        return sprintf('INV/%04d%02d/%s/%04d', $year, $month, $tenant->code, $sequence);
    }

    /**
     * Urutan nomor invoice berikutnya untuk mitra & periode tertentu.
     *
     * Dibaca sekali lalu ditambah manual pada loop generator agar tidak
     * melakukan satu query per pelanggan.
     */
    public static function nextSequence(Tenant $tenant, int $year, int $month): int
    {
        $prefix = sprintf('INV/%04d%02d/%s/', $year, $month, $tenant->code);

        $last = static::query()
            ->forTenant($tenant)
            ->withTrashed()
            ->where('invoice_number', 'like', $prefix.'%')
            ->pluck('invoice_number')
            ->map(fn (string $number): int => (int) substr($number, -4))
            ->max() ?? 0;

        return $last + 1;
    }

    /**
     * Awal periode (tanggal 1) sebagai objek Carbon.
     */
    public function periodStart(): Carbon
    {
        return Carbon::create($this->period_year, $this->period_month, 1)->startOfDay();
    }
}
