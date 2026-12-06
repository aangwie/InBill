<?php

namespace App\Services\PublicStatus;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\InternetNumber;

/**
 * Pencarian status pembayaran untuk pelanggan tanpa login.
 *
 * Semua query memakai `withoutTenantScope()` karena halaman publik tidak
 * memiliki konteks mitra: pelanggan hanya mengetahui nomor internetnya,
 * bukan mitra tempat ia terdaftar.
 */
class PaymentStatusLookup
{
    /**
     * Cari tagihan seorang pelanggan pada periode tertentu.
     */
    public function lookup(string $internetNumber, int $year, int $month): PaymentStatusResult
    {
        // Nomor internet hanya berisi angka; spasi/titik/huruf dibuang agar
        // pelanggan boleh menulis "001 00000042" atau "00100000042".
        $number = InternetNumber::digitsOnly($internetNumber);

        if ($number === '') {
            return PaymentStatusResult::notFound(trim($internetNumber), $year, $month);
        }

        $customers = Customer::query()
            ->withoutTenantScope()
            ->with('tenant')
            ->where('internet_number', $number)
            ->get();

        if ($customers->isEmpty()) {
            return PaymentStatusResult::notFound($number, $year, $month);
        }

        $invoices = Invoice::query()
            ->withoutTenantScope()
            ->with([
                'customer.tenant',
                'tenant',
                'payments' => fn ($query) => $query->paid()->orderBy('paid_at'),
            ])
            ->whereIn('customer_id', $customers->pluck('id'))
            ->period($year, $month)
            ->orderBy('id')
            ->get();

        if ($invoices->isEmpty()) {
            // Nomor yang sama dipakai beberapa mitra → tidak boleh menampilkan
            // data pelanggan mana pun tanpa kepastian.
            if ($customers->count() > 1) {
                return PaymentStatusResult::ambiguous($number, $year, $month);
            }

            return PaymentStatusResult::missing($customers->first(), $year, $month);
        }

        if ($invoices->count() > 1) {
            return PaymentStatusResult::ambiguous($number, $year, $month);
        }

        return PaymentStatusResult::fromInvoice($invoices->first());
    }

    /**
     * Total pembayaran lunas pada sebuah tagihan.
     *
     * Nilai diambil dari riwayat pembayaran; bila tidak ada baris pembayaran
     * (mis. tagihan ditandai lunas tanpa pencatatan kas), dipakai
     * `paid_amount` yang tersimpan pada tagihan.
     */
    public function paidTotal(Invoice $invoice): float
    {
        $payments = $invoice->relationLoaded('payments')
            ? $invoice->payments
            : $invoice->payments()->paid()->get();

        $total = (float) $payments
            ->filter(fn (Payment $payment): bool => $payment->isPaid())
            ->sum('amount');

        return $total > 0 ? $total : (float) $invoice->paid_amount;
    }

    /**
     * Daftar tahun yang dapat dipilih (tahun berjalan ± beberapa tahun).
     *
     * @return list<int>
     */
    public function availableYears(int $span = 5): array
    {
        $current = (int) now()->year;

        $years = [];

        for ($year = $current + 1; $year >= $current - $span; $year--) {
            $years[] = $year;
        }

        return $years;
    }
}
