<?php

namespace App\Services\Pdf;

use App\Models\Invoice;
use Dompdf\Dompdf;

/**
 * Pembuat PDF kwitansi/tagihan yang siap cetak.
 *
 * Template sengaja memakai CSS inline (bukan Tailwind) karena dompdf hanya
 * memahami CSS2 terbatas: tanpa grid/flex, tanpa variabel CSS.
 */
class InvoicePdfRenderer
{
    /**
     * Render tagihan menjadi dokumen PDF (biner).
     */
    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing([
            'customer.tenant',
            'customer.router',
            'tenant',
            'payments' => fn ($query) => $query->paid()->orderBy('paid_at'),
        ]);

        $dompdf = new Dompdf($this->options());

        $dompdf->loadHtml($this->html($invoice), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Nama berkas yang dipakai saat diunduh.
     */
    public function filename(Invoice $invoice): string
    {
        $number = str_replace(['/', '\\'], '-', (string) $invoice->invoice_number);

        return 'kwitansi-'.$number.'.pdf';
    }

    /**
     * @return array<string, mixed>
     */
    protected function options(): array
    {
        $tempDir = storage_path('app/dompdf');

        // dompdf membutuhkan folder sementara yang dapat ditulis.
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        return [
            'defaultFont' => 'DejaVu Sans',
            // Tagihan hanya berisi teks & tabel: tidak perlu akses berkas/jaringan.
            'isRemoteEnabled' => false,
            'isJavascriptEnabled' => false,
            'chroot' => storage_path(),
            'tempDir' => $tempDir,
            'dpi' => 110,
        ];
    }

    protected function html(Invoice $invoice): string
    {
        return view('pdf.invoice-receipt', [
            'invoice' => $invoice,
            'customer' => $invoice->customer,
            'tenant' => $invoice->tenant,
            'payments' => $invoice->payments,
            'paidTotal' => (float) $invoice->payments->sum('amount'),
            'printedAt' => now(),
        ])->render();
    }

    /**
     * Opsi dompdf yang dipakai (untuk pengujian).
     *
     * @return array<string, mixed>
     */
    public function dompdfOptions(): array
    {
        return $this->options();
    }
}
