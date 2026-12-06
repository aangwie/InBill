<?php

namespace App\Http\Controllers;

use App\Http\Requests\PublicStatusLookupRequest;
use App\Models\Invoice;
use App\Services\Pdf\InvoicePdfRenderer;
use App\Services\PublicStatus\PaymentStatusLookup;
use App\Services\PublicStatus\PaymentStatusResult;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Halaman publik untuk memeriksa status pembayaran pelanggan.
 *
 * Pelanggan memasukkan nomor internet + bulan + tahun, lalu melihat status
 * tagihannya. Bila sudah lunas, kwitansi dapat diunduh sebagai PDF siap cetak.
 *
 * Halaman ini tidak memakai middleware `tenant` karena pengunjung tidak login;
 * seluruh pencarian dilakukan lintas tenant (lihat PaymentStatusLookup).
 */
class PublicPaymentStatusController extends Controller
{
    public function index(PaymentStatusLookup $lookup): View
    {
        return $this->view($lookup, null, []);
    }

    /**
     * Proses pencarian status pembayaran.
     */
    public function check(
        PublicStatusLookupRequest $request,
        PaymentStatusLookup $lookup,
    ): View {
        $data = $request->validated();

        $result = $lookup->lookup(
            (string) $data['internet_number'],
            (int) $data['period_year'],
            (int) $data['period_month'],
        );

        return $this->view($lookup, $result, [
            'internet_number' => (string) $data['internet_number'],
            'period_month' => (int) $data['period_month'],
            'period_year' => (int) $data['period_year'],
        ]);
    }

    /**
     * Unduh kwitansi PDF. Hanya tersedia lewat URL bertanda tangan (signed)
     * agar data tagihan tidak dapat ditebak dari nomor urut.
     */
    public function receipt(int $invoice, InvoicePdfRenderer $renderer): HttpResponse
    {
        $record = Invoice::query()
            ->withoutTenantScope()
            ->with(['customer.tenant', 'tenant'])
            ->findOrFail($invoice);

        // Kwitansi hanya untuk tagihan lunas; selain itu dianggap tidak ada.
        abort_unless($record->isPaid(), HttpResponse::HTTP_NOT_FOUND);

        $pdf = $renderer->render($record);

        return response($pdf, HttpResponse::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$renderer->filename($record).'"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    /**
     * @param  array<string, mixed>  $old
     */
    protected function view(PaymentStatusLookup $lookup, ?PaymentStatusResult $result, array $old): View
    {
        return view('public.status', [
            'months' => Invoice::MONTHS,
            'years' => $lookup->availableYears(),
            'defaultMonth' => $old['period_month'] ?? (int) now()->month,
            'defaultYear' => $old['period_year'] ?? (int) now()->year,
            'internetNumber' => $old['internet_number'] ?? '',
            'result' => $result,
            'paidTotal' => $result?->invoice !== null ? $lookup->paidTotal($result->invoice) : 0.0,
            'receiptUrl' => $result?->invoice !== null && $result->isPaid()
                ? URL::temporarySignedRoute(
                    'public.receipt',
                    now()->addHours(24),
                    ['invoice' => $result->invoice->getKey()],
                )
                : null,
        ]);
    }
}
