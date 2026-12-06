<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InvoiceGenerateRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Services\Billing\ArrearsService;
use App\Services\Billing\InvoiceGenerator;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));
        $customerId = (int) $request->query('customer_id', 0);

        $invoices = Invoice::query()
            ->with(['customer', 'tenant'])
            ->when($customerId > 0, fn (Builder $query) => $query->where('customer_id', $customerId))
            ->when($year >= 2000, fn (Builder $query) => $query->where('period_year', $year))
            ->when($month >= 1 && $month <= 12, fn (Builder $query) => $query->where('period_month', $month))
            ->when(
                in_array($status, array_keys(Invoice::STATUSES), true),
                fn (Builder $query) => $query->where('status', $status)
            )
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('invoice_number', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', function (Builder $customer) use ($search): void {
                            $customer->where('name', 'like', '%'.$search.'%')
                                ->orWhere('internet_number', 'like', '%'.$search.'%');
                        });
                });
            })
            ->orderByDesc('id')
            ->paginate(min((int) $request->query('per_page', 20), 100));

        return InvoiceResource::collection($invoices);
    }

    public function show(Invoice $invoice): InvoiceResource
    {
        return new InvoiceResource($invoice->load(['customer', 'tenant']));
    }

    /**
     * Buat tagihan satu periode (manual / backfill).
     */
    public function generate(InvoiceGenerateRequest $request, InvoiceGenerator $generator): JsonResponse
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null) {
            return response()->json([
                'message' => 'Pembuatan tagihan harus dilakukan sebagai admin mitra.',
                'code' => 'tenant_required',
            ], Response::HTTP_FORBIDDEN);
        }

        $tenant = Tenant::query()->findOrFail($tenantId);

        $result = $generator->forTenant(
            $tenant,
            (int) $request->integer('period_year'),
            (int) $request->integer('period_month'),
            $request->boolean('include_inactive'),
        );

        return response()->json([
            'message' => $result->summary(),
            'data' => $result->toArray(),
        ], Response::HTTP_CREATED);
    }

    /**
     * Tandai tagihan lunas.
     */
    public function pay(Invoice $invoice): JsonResponse
    {
        if ($invoice->isPaid()) {
            return response()->json([
                'message' => 'Tagihan ini sudah lunas.',
                'code' => 'already_paid',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $invoice->markPaid();

        return response()->json([
            'message' => 'Tagihan ditandai lunas.',
            'data' => new InvoiceResource($invoice->fresh()->load(['customer', 'tenant'])),
        ]);
    }

    /**
     * Ringkasan tunggakan per pelanggan.
     */
    public function arrears(Request $request, ArrearsService $arrears): JsonResponse
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null) {
            return response()->json([
                'message' => 'Laporan tunggakan tersedia per mitra.',
                'code' => 'tenant_required',
            ], Response::HTTP_FORBIDDEN);
        }

        $rows = $arrears->reportForTenant($tenantId);

        return response()->json([
            'data' => $rows->map(fn (array $row): array => [
                'customer_id' => $row['customer_id'],
                'internet_number' => $row['internet_number'],
                'name' => $row['name'],
                'whatsapp' => $row['whatsapp'],
                'amount' => $row['amount'],
            ])->values(),
            'summary' => [
                'customers' => $rows->count(),
                'total_amount' => round((float) $rows->sum('amount'), 2),
            ],
        ]);
    }
}
