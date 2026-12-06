<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesDataTable;
use App\Http\Controllers\Admin\Concerns\RequiresTenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GatewayChargeRequest;
use App\Http\Requests\Admin\StorePaymentRequest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    use HandlesDataTable, RequiresTenantContext;

    public function index(Request $request): View
    {
        $tenant = app(TenantContext::class)->tenant();
        $tenantId = $tenant?->getKey();

        $search = trim((string) $request->query('search', ''));
        $method = (string) $request->query('method', '');
        $status = (string) $request->query('status', '');
        $perPage = $this->perPage($request);

        [$sort, $dir] = $this->sortParams(
            $request,
            ['payment_number', 'method', 'amount', 'status', 'paid_at', 'created_at'],
            'created_at',
            'desc',
        );

        $query = Payment::query()
            ->with(['invoice', 'customer', 'collector', 'tenant', 'settlement'])
            ->when($tenantId !== null, fn (Builder $q) => $q->where('tenant_id', $tenantId))
            ->when(
                in_array($method, array_keys(Payment::METHODS), true),
                fn (Builder $q) => $q->where('method', $method)
            )
            ->when(
                in_array($status, array_keys(Payment::STATUSES), true),
                fn (Builder $q) => $q->where('status', $status)
            )
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $inner) use ($search): void {
                    $inner->where('payment_number', 'like', '%'.$search.'%')
                        ->orWhere('external_id', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', function (Builder $customer) use ($search): void {
                            $customer->where('name', 'like', '%'.$search.'%')
                                ->orWhere('internet_number', 'like', '%'.$search.'%')
                                ->orWhere('whatsapp', 'like', '%'.$search.'%');
                        })
                        ->orWhereHas('invoice', function (Builder $invoice) use ($search): void {
                            $invoice->where('invoice_number', 'like', '%'.$search.'%');
                        });
                });
            })
            ->orderBy($sort, $dir)
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.payments.index', [
            'payments' => $query,
            'summary' => $this->summaryFor($tenantId),
            'search' => $search,
            'method' => $method,
            'status' => $status,
            'methods' => Payment::METHODS,
            'statuses' => Payment::STATUSES,
            'tenant' => $tenant,
            'canManage' => $tenant !== null,
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions,
        ]);
    }

    /**
     * Hapus massal riwayat pembayaran (permanen).
     *
     * Nominal tagihan dikembalikan (reversal) agar status lunas/belum bayar
     * tetap konsisten dengan sisa riwayat yang ada.
     */
    public function bulkDestroy(Request $request, PaymentService $payments): RedirectResponse
    {
        $this->requireTenantContext();

        $ids = $this->selectedIds($request);

        if ($ids === []) {
            return back()->withErrors(['bulk' => 'Pilih minimal satu pembayaran untuk dihapus.']);
        }

        $records = Payment::query()->whereIn('id', $ids)->get();

        DB::transaction(function () use ($records, $payments): void {
            foreach ($records as $payment) {
                $payments->deleteWithReversal($payment, force: true);
            }
        });

        return back()->with('status', $records->count().' pembayaran dihapus permanen dan nominal tagihan disesuaikan.');
    }

    /**
     * Ringkasan kas masuk bulan berjalan (opsional dibatasi satu mitra).
     *
     * @return array<string, float>
     */
    protected function summaryFor(?int $tenantId): array
    {
        $base = fn () => Payment::query()
            ->when($tenantId !== null, fn (Builder $q) => $q->where('tenant_id', $tenantId));

        $thisMonth = fn () => $base()->paid()
            ->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()]);

        return [
            'paid_this_month' => (float) $thisMonth()->sum('amount'),
            'pending' => (float) $base()->pending()->sum('amount'),
            'cash' => (float) $thisMonth()->method(Payment::METHOD_CASH)->sum('amount'),
            'transfer' => (float) $thisMonth()->method(Payment::METHOD_TRANSFER)->sum('amount'),
            'gateway' => (float) $thisMonth()->method(Payment::METHOD_GATEWAY)->sum('amount'),
        ];
    }

    public function show(Payment $payment): View
    {
        $payment->load(['invoice.customer', 'customer', 'collector', 'tenant']);

        return view('admin.payments.show', [
            'payment' => $payment,
            'canManage' => app(TenantContext::class)->hasTenant(),
        ]);
    }

    /**
     * Catat pembayaran tunai / transfer manual dari halaman tagihan.
     */
    public function store(StorePaymentRequest $request, Invoice $invoice, PaymentService $payments): RedirectResponse
    {
        $this->requireTenantContext();

        try {
            $payment = $payments->recordManual($invoice, [
                'method' => (string) $request->input('method'),
                'amount' => (float) $request->input('amount'),
                'notes' => $request->input('notes'),
                'proof' => $request->file('proof'),
            ], $request->user());
        } catch (PaymentException $e) {
            return back()->withInput()->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.invoices.show', $invoice)
            ->with('status', sprintf(
                'Pembayaran %s sebesar Rp %s tercatat (%s).',
                $payment->payment_number,
                number_format((float) $payment->amount, 0, ',', '.'),
                $payment->methodLabel()
            ));
    }

    /**
     * Buat permintaan pembayaran QRIS / Virtual Account.
     */
    public function charge(GatewayChargeRequest $request, Invoice $invoice, PaymentService $payments): RedirectResponse
    {
        $this->requireTenantContext();

        try {
            $payment = $payments->initiateGateway($invoice, (string) $request->input('channel'));
        } catch (PaymentException|PaymentGatewayException $e) {
            $message = $e instanceof PaymentGatewayException ? $e->userMessage() : $e->getMessage();

            return back()->withInput()->withErrors(['payment' => $message]);
        }

        return redirect()
            ->route('admin.payments.show', $payment)
            ->with('status', 'Permintaan pembayaran dibuat. Instruksi pembayaran tersedia di halaman ini.');
    }

    /**
     * Unduh bukti transfer (disimpan pada disk privat).
     */
    public function downloadProof(Payment $payment): StreamedResponse
    {
        abort_if($payment->proof_path === null, 404, 'Pembayaran ini tidak memiliki bukti transfer.');

        $disk = Storage::disk('local');

        abort_unless($disk->exists($payment->proof_path), 404, 'Berkas bukti transfer tidak ditemukan.');

        $extension = pathinfo($payment->proof_path, PATHINFO_EXTENSION);

        return $disk->download($payment->proof_path, 'bukti-'.$payment->payment_number.'.'.$extension);
    }
}
