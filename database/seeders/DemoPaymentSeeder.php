<?php

namespace Database\Seeders;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data contoh kas masuk agar halaman Pembayaran langsung terisi:
 *
 *  - setiap tagihan lunas pada seeder sebelumnya diberi satu pembayaran
 *    (tunai atau transfer manual, bergantian)
 *  - satu tagihan terbuka diberi permintaan QRIS berstatus pending
 *
 * Nominal diambil dari `paid_amount` invoice sehingga total kas masuk selalu
 * konsisten dengan status tagihan.
 */
class DemoPaymentSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->where('slug', 'netindo-net')->first();
        $admin = User::query()->where('email', 'admin@netindo.test')->first();

        if ($tenant === null || $admin === null) {
            return;
        }

        $paidInvoices = Invoice::query()
            ->forTenant($tenant->getKey())
            ->paid()
            ->where('paid_amount', '>', 0)
            ->whereDoesntHave('payments')
            ->orderBy('id')
            ->get();

        foreach ($paidInvoices as $index => $invoice) {
            $method = $index % 3 === 0 ? Payment::METHOD_TRANSFER : Payment::METHOD_CASH;

            Payment::query()->create([
                'tenant_id' => $tenant->getKey(),
                'invoice_id' => $invoice->getKey(),
                'customer_id' => $invoice->customer_id,
                'payment_number' => Payment::generateNumber(
                    $tenant,
                    (int) $invoice->period_year,
                    (int) $invoice->period_month
                ),
                'method' => $method,
                'amount' => (float) $invoice->paid_amount,
                'status' => Payment::STATUS_PAID,
                'collected_by' => $admin->getKey(),
                'collected_at' => $invoice->paid_at,
                'paid_at' => $invoice->paid_at,
                'notes' => $method === Payment::METHOD_TRANSFER
                    ? 'Transfer bank, bukti diverifikasi admin.'
                    : 'Diterima tunai di kantor mitra.',
            ]);
        }

        $openInvoice = Invoice::query()
            ->forTenant($tenant->getKey())
            ->open()
            ->whereDoesntHave('payments')
            ->orderBy('id')
            ->first();

        if ($openInvoice === null) {
            return;
        }

        $number = Payment::generateNumber(
            $tenant,
            (int) $openInvoice->period_year,
            (int) $openInvoice->period_month
        );

        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'invoice_id' => $openInvoice->getKey(),
            'customer_id' => $openInvoice->customer_id,
            'payment_number' => $number,
            // external_id wajib sama dengan order id yang dikirim ke gateway,
            // agar webhook dapat menemukan pembayaran ini.
            'external_id' => $number,
            'method' => Payment::METHOD_GATEWAY,
            'channel' => 'qris',
            'provider' => Payment::PROVIDER_MIDTRANS,
            'amount' => $openInvoice->outstandingAmount(),
            'status' => Payment::STATUS_PENDING,
            'qr_string' => '00020101021226670016COM.EXAMPLE.WWW01189360000000000000000215ID10202612081030360',
            'expires_at' => now()->addDay(),
        ]);
    }
}
