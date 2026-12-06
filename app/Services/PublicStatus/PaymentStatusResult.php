<?php

namespace App\Services\PublicStatus;

use App\Models\Customer;
use App\Models\Invoice;

/**
 * Hasil pencarian status pembayaran pada halaman publik.
 *
 * Halaman publik tidak memiliki konteks mitra, sehingga pencarian dilakukan
 * lintas tenant. Karena `internet_number` hanya unik per mitra, hasil bisa
 * ambigu bila nomor yang sama dipakai lebih dari satu mitra.
 */
final class PaymentStatusResult
{
    /** Tagihan ditemukan dan sudah lunas. */
    public const PAID = 'paid';

    /** Tagihan ditemukan tetapi belum dibayar / menunggak. */
    public const UNPAID = 'unpaid';

    /** Pelanggan ada, tetapi belum ada tagihan untuk periode tersebut. */
    public const MISSING = 'missing';

    /** Nomor internet tidak terdaftar. */
    public const NOT_FOUND = 'not_found';

    /** Nomor internet dipakai lebih dari satu mitra sehingga tidak dapat dipastikan. */
    public const AMBIGUOUS = 'ambiguous';

    public function __construct(
        public readonly string $status,
        public readonly string $internetNumber,
        public readonly int $year,
        public readonly int $month,
        public readonly ?Customer $customer = null,
        public readonly ?Invoice $invoice = null,
    ) {}

    public static function notFound(string $internetNumber, int $year, int $month): self
    {
        return new self(self::NOT_FOUND, $internetNumber, $year, $month);
    }

    public static function ambiguous(string $internetNumber, int $year, int $month): self
    {
        return new self(self::AMBIGUOUS, $internetNumber, $year, $month);
    }

    public static function missing(Customer $customer, int $year, int $month): self
    {
        return new self(self::MISSING, (string) $customer->internet_number, $year, $month, $customer);
    }

    /**
     * Bangun hasil dari tagihan yang ditemukan (lunas atau belum).
     */
    public static function fromInvoice(Invoice $invoice): self
    {
        return new self(
            status: $invoice->isPaid() ? self::PAID : self::UNPAID,
            internetNumber: (string) ($invoice->customer?->internet_number ?? ''),
            year: (int) $invoice->period_year,
            month: (int) $invoice->period_month,
            customer: $invoice->customer,
            invoice: $invoice,
        );
    }

    public function isPaid(): bool
    {
        return $this->status === self::PAID;
    }

    public function isUnpaid(): bool
    {
        return $this->status === self::UNPAID;
    }

    /**
     * Tagihan (dan pelanggan) berhasil ditemukan.
     */
    public function hasInvoice(): bool
    {
        return $this->invoice !== null;
    }

    public function periodLabel(): string
    {
        return (Invoice::MONTHS[$this->month] ?? (string) $this->month).' '.$this->year;
    }
}
