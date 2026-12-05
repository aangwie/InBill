<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GatewayChargeRequest;
use App\Http\Requests\Admin\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = trim((string) $request->query('search', ''));
        $method = (string) $request->query('method', '');
        $status = (string) $request->query('status', '');
        $invoiceId = (int) $request->query('invoice_id', 0);

        $payments = Payment::query()
            ->with(['invoice', 'customer', 'collector'])
            ->when($invoiceId > 0, fn (Builder $q) => $q->where('invoice_id', $invoiceId))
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
                        ->orWhereHas('customer', function (Builder $customer) use ($search): void {
                            $customer->where('name', 'like', '%'.$search.'%')
                                ->orWhere('internet_number', 'like', '%'.$search.'%');
                        });
                });
            })
            ->orderByDesc('id')
            ->paginate(min((int) $request->query('per_page', 20), 100));

        return PaymentResource::collection($payments);
    }

    public function show(Payment $payment): PaymentResource
    {
        return new PaymentResource($payment->load(['invoice', 'customer', 'collector']));
    }

    /**
     * Catat pembayaran manual (tunai / transfer + bukti).
     */
    public function store(StorePaymentRequest $request, Invoice $invoice, PaymentService $payments): JsonResponse
    {
        try {
            $payment = $payments->recordManual($invoice, [
                'method' => (string) $request->input('method'),
                'amount' => (float) $request->input('amount'),
                'notes' => $request->input('notes'),
                'proof' => $request->file('proof'),
            ], $request->user());
        } catch (PaymentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'payment_rejected',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return (new PaymentResource($payment->load(['invoice', 'customer', 'collector'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Buat permintaan pembayaran QRIS / Virtual Account.
     */
    public function charge(GatewayChargeRequest $request, Invoice $invoice, PaymentService $payments): JsonResponse
    {
        try {
            $payment = $payments->initiateGateway($invoice, (string) $request->input('channel'));
        } catch (PaymentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'payment_rejected',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (PaymentGatewayException $e) {
            return response()->json([
                'message' => $e->userMessage(),
                'code' => 'gateway_error',
            ], Response::HTTP_BAD_GATEWAY);
        }

        return (new PaymentResource($payment->load(['invoice', 'customer'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Daftar kanal gateway yang tersedia untuk mitra aktif.
     */
    public function channels(PaymentService $payments): JsonResponse
    {
        $tenant = app(TenantContext::class)->tenant();

        return response()->json([
            'data' => collect(Payment::CHANNELS)
                ->map(fn (string $label, string $value): array => [
                    'value' => $value,
                    'label' => $label,
                ])
                ->values(),
            'provider' => $payments->providerFor($tenant),
        ]);
    }
}
