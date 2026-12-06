<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesDataTable;
use App\Http\Controllers\Admin\Concerns\PurgesRecords;
use App\Http\Controllers\Admin\Concerns\RequiresTenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BillingSettingsRequest;
use App\Http\Requests\Admin\InvoiceGenerateRequest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use App\Services\Billing\ArrearsService;
use App\Services\Billing\InvoiceGenerator;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentService;
use App\Services\WhatsApp\WhatsAppNotifier;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    use HandlesDataTable, PurgesRecords, RequiresTenantContext;

    public function index(
        Request $request,
        ArrearsService $arrears,
    ): View {
        $tenant = app(TenantContext::class)->tenant();

        // Super Admin hanya melihat (tanpa konteks mitra untuk aksi tulis).
        $tenantId = $tenant?->getKey();

        [$year, $month] = $this->resolvePeriod($request);

        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));
        $perPage = $this->perPage($request);

        [$sort, $dir] = $this->sortParams(
            $request,
            ['invoice_number', 'base_amount', 'arrears_amount', 'total_amount', 'due_date', 'status'],
            'total_amount',
            'desc',
        );

        $invoices = Invoice::query()
            ->with(['customer', 'tenant'])
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->period($year, $month)
            ->when(
                in_array($status, array_keys(Invoice::STATUSES), true),
                fn (Builder $query) => $query->where('status', $status)
            )
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('invoice_number', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', function (Builder $customer) use ($search): void {
                            $customer->where('name', 'like', '%'.$search.'%')
                                ->orWhere('internet_number', 'like', '%'.$search.'%')
                                ->orWhere('whatsapp', 'like', '%'.$search.'%');
                        });
                });
            })
            ->orderBy($sort, $dir)
            ->paginate($perPage)
            ->withQueryString();

        $periodQuery = Invoice::query()
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->period($year, $month);

        $periodTotals = [
            'invoices' => (clone $periodQuery)->count(),
            'billed' => (float) (clone $periodQuery)->sum('total_amount'),
            'paid' => (float) (clone $periodQuery)->paid()->sum('paid_amount'),
            'outstanding' => (float) (clone $periodQuery)->open()
                ->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as outstanding')
                ->value('outstanding'),
            'arrears' => (float) (clone $periodQuery)->sum('arrears_amount'),
            'paid_count' => (clone $periodQuery)->paid()->count(),
            'open_count' => (clone $periodQuery)->open()->count(),
        ];

        return view('admin.invoices.index', [
            'invoices' => $invoices,
            'tenant' => $tenant,
            'canManage' => $tenant !== null,
            'year' => $year,
            'month' => $month,
            'status' => $status,
            'search' => $search,
            'statuses' => Invoice::STATUSES,
            'months' => Invoice::MONTHS,
            'periodTotals' => $periodTotals,
            'arrearsTotal' => $tenantId !== null ? $arrears->totalForTenant($tenantId, $year, $month) : 0.0,
            'billingDueDay' => $tenant?->billingDueDay() ?? Tenant::DEFAULT_BILLING_DUE_DAY,
            'nextDueDate' => $tenant?->billingDueDateFor($year, $month),
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions,
        ]);
    }

    /**
     * Hapus massal tagihan (permanen), termasuk tunggakan yang tersimpan
     * sebagai invoice.
     *
     * Pembayaran yang menempel pada tagihan ikut dihapus agar tidak ada data
     * pembayaran tanpa tagihan.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->requireTenantContext();

        $ids = $this->selectedIds($request);

        if ($ids === []) {
            return back()->withErrors(['bulk' => 'Pilih minimal satu tagihan untuk dihapus.']);
        }

        $invoices = Invoice::query()->whereIn('id', $ids)->get();

        DB::transaction(function () use ($invoices): void {
            foreach ($invoices as $invoice) {
                $invoice->payments()->forceDelete();
                $this->purge($invoice);
            }
        });

        return back()->with('status', $invoices->count().' tagihan dihapus permanen beserta pembayaran terkait.');
    }

    public function show(Invoice $invoice, PaymentService $payments, WhatsAppNotifier $whatsapp): View
    {
        $invoice->load(['customer.router', 'tenant', 'carriedFrom', 'carriedInto']);

        $paymentsList = $invoice->payments()
            ->with('collector')
            ->orderByDesc('id')
            ->get();

        $whatsappSession = $whatsapp->sessionFor((int) $invoice->tenant_id);

        return view('admin.invoices.show', [
            'invoice' => $invoice,
            'canManage' => app(TenantContext::class)->hasTenant(),
            'payments' => $paymentsList,
            'paymentSummary' => $payments->summaryFor($invoice),
            'channels' => Payment::CHANNELS,
            'methods' => [Payment::METHOD_CASH => Payment::METHODS[Payment::METHOD_CASH], Payment::METHOD_TRANSFER => Payment::METHODS[Payment::METHOD_TRANSFER]],
            'gatewayReady' => $payments->gatewayReady(),
            'gatewayProvider' => $payments->providerFor(),
            'whatsappConnected' => $whatsappSession->isConnected(),
        ]);
    }

    /**
     * Batalkan status lunas (salah klik) → kembali belum bayar.
     *
     * Pembayaran yang terkait diarsipkan agar laporan kas masuk ikut terkoreksi.
     */
    public function revertPaid(Invoice $invoice, WhatsAppNotifier $whatsapp): RedirectResponse
    {
        $this->requireTenantContext();

        if (! $invoice->isPaid()) {
            return back()->withErrors(['invoice' => 'Tagihan ini belum berstatus lunas.']);
        }

        $invoice->revertToUnpaid();

        // Beri tahu pelanggan bila notifikasi "belum bayar" diaktifkan mitra.
        $whatsapp->notifyUnpaid($invoice->fresh(), false);

        return back()->with('status', sprintf(
            'Status tagihan %s (%s) dikembalikan menjadi BELUM BAYAR. Pembayaran terkait diarsipkan.',
            $invoice->invoice_number,
            $invoice->periodLabel(),
        ));
    }

    /**
     * Kirim pengingat WhatsApp untuk tagihan yang belum lunas.
     */
    public function sendReminder(Invoice $invoice, WhatsAppNotifier $whatsapp): RedirectResponse
    {
        $this->requireTenantContext();

        if ($invoice->isPaid()) {
            return back()->withErrors(['invoice' => 'Tagihan ini sudah lunas, tidak perlu pengingat.']);
        }

        $session = $whatsapp->sessionFor((int) $invoice->tenant_id);

        if (! $session->isConnected()) {
            return back()->withErrors([
                'invoice' => 'WhatsApp mitra belum terhubung. Buka menu WhatsApp lalu scan QR terlebih dahulu.',
            ]);
        }

        $sent = $whatsapp->notifyUnpaid($invoice, true);

        if (! $sent) {
            return back()->withErrors([
                'invoice' => 'Pengingat gagal dikirim. Pastikan nomor WhatsApp pelanggan terisi dan gateway berjalan.',
            ]);
        }

        return back()->with('status', 'Pengingat WhatsApp dikirim ke '.($invoice->customer?->whatsapp ?? 'pelanggan').'.');
    }

    /**
     * Buat tagihan satu periode secara manual (mis. mengejar periode terlewat).
     */
    public function generate(InvoiceGenerateRequest $request, InvoiceGenerator $generator): RedirectResponse
    {
        $tenant = $this->requireTenantContext();

        $year = (int) $request->integer('period_year');
        $month = (int) $request->integer('period_month');

        $result = $generator->forTenant(
            $tenant,
            $year,
            $month,
            $request->boolean('include_inactive'),
        );

        return redirect()
            ->route('admin.invoices.index', ['year' => $year, 'month' => $month])
            ->with('status', $result->summary())
            ->with('generation_messages', $result->messages);
    }

    /**
     * Tandai tagihan lunas (pencatatan pembayaran sederhana).
     *
     * Tetap dicatat sebagai pembayaran tunai agar setiap tagihan lunas selalu
     * memiliki jejak kas masuk pada tabel `payments`.
     */
    public function markPaid(Invoice $invoice, PaymentService $payments, Request $request): RedirectResponse
    {
        $this->requireTenantContext();

        if ($invoice->isPaid()) {
            return back()->withErrors(['invoice' => 'Tagihan ini sudah lunas.']);
        }

        try {
            $payment = $payments->recordManual($invoice, [
                'method' => Payment::METHOD_CASH,
                'amount' => $invoice->outstandingAmount(),
                'notes' => 'Ditandai lunas dari halaman tagihan.',
            ], $request->user());
        } catch (PaymentException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

        return back()->with('status', sprintf(
            'Tagihan %s (%s) lunas. Pembayaran %s tercatat sebesar Rp %s.',
            $invoice->invoice_number,
            $invoice->periodLabel(),
            $payment->payment_number,
            number_format((float) $payment->amount, 0, ',', '.')
        ));
    }

    /**
     * Simpan tanggal jatuh tempo mitra (dipakai scheduler).
     */
    public function updateSettings(BillingSettingsRequest $request): RedirectResponse
    {
        $tenant = $this->requireTenantContext();

        $settings = $tenant->settings ?? [];
        $settings['billing_due_day'] = (int) $request->integer('billing_due_day');

        $tenant->forceFill(['settings' => $settings])->save();

        return back()->with('status', sprintf(
            'Tanggal jatuh tempo mitra diset ke tanggal %d setiap bulan.',
            $settings['billing_due_day']
        ));
    }

    /**
     * @return array{0: int, 1: int}
     */
    protected function resolvePeriod(Request $request): array
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        if ($month < 1 || $month > 12) {
            $month = (int) now()->month;
        }

        if ($year < 2000 || $year > 2100) {
            $year = (int) now()->year;
        }

        return [$year, $month];
    }
}
