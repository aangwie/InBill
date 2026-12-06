<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\MikroTikException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CustomerImportConfirmRequest;
use App\Http\Requests\Admin\CustomerImportPreviewRequest;
use App\Http\Requests\Admin\CustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Models\Router;
use App\Services\MikroTik\CustomerImportService;
use App\Services\MikroTik\ImportOptions;
use App\Support\InternetNumber;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class CustomerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = trim((string) $request->query('search', ''));
        $service = (string) $request->query('service', '');
        $status = (string) $request->query('status', '');
        $routerId = (int) $request->query('router_id', 0);

        $customers = Customer::query()
            ->with(['router', 'tenant'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('internet_number', 'like', '%'.$search.'%')
                        ->orWhere('mikrotik_username', 'like', '%'.$search.'%')
                        ->orWhere('whatsapp', 'like', '%'.$search.'%')
                        ->orWhere('ip_address', 'like', '%'.$search.'%');
                });
            })
            ->when(
                in_array($service, array_keys(Customer::SERVICE_TYPES), true),
                fn ($query) => $query->where('mikrotik_service_type', $service)
            )
            ->when(
                in_array($status, array_keys(Customer::STATUSES), true),
                fn ($query) => $query->where('status', $status)
            )
            ->when($routerId > 0, fn ($query) => $query->where('router_id', $routerId))
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 20), 100));

        return CustomerResource::collection($customers);
    }

    public function store(CustomerRequest $request): JsonResponse
    {
        $tenantId = app(TenantContext::class)->id();

        $data = $request->validated();

        // Kosong → nomor internet dibangkitkan otomatis oleh model.
        if (InternetNumber::digitsOnly((string) ($data['internet_number'] ?? '')) === '') {
            unset($data['internet_number']);
        }

        $customer = Customer::query()->create([
            ...$data,
            'tenant_id' => $tenantId,
        ]);

        return (new CustomerResource($customer->load(['router', 'tenant'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Customer $customer): CustomerResource
    {
        return new CustomerResource($customer->load(['router', 'tenant']));
    }

    public function update(CustomerRequest $request, Customer $customer): CustomerResource
    {
        $data = $request->validated();

        // Nomor dikosongkan saat mengubah data lain → nomor lama dipertahankan.
        if (InternetNumber::digitsOnly((string) ($data['internet_number'] ?? '')) === '') {
            unset($data['internet_number']);
        }

        $customer->update($data);

        return new CustomerResource($customer->load(['router', 'tenant']));
    }

    public function destroy(Customer $customer): JsonResponse
    {
        $customer->delete();

        return response()->json(['message' => 'Pelanggan dihapus.']);
    }

    /**
     * Pratinjau impor: kembalikan seluruh baris + status duplikasi sehingga
     * aplikasi Flutter dapat menampilkan checkbox per pelanggan.
     */
    public function importPreview(
        CustomerImportPreviewRequest $request,
        CustomerImportService $importService,
    ): JsonResponse {
        $router = Router::query()->findOrFail($request->integer('router_id'));
        $options = $this->importOptions($request);

        try {
            $rows = $importService->preview($router, $options);
        } catch (MikroTikException $e) {
            return $this->mikrotikError($e);
        }

        return response()->json([
            'router' => [
                'id' => $router->getKey(),
                'name' => $router->name,
                'endpoint' => $router->endpointLabel(),
            ],
            'options' => $options->toArray(),
            'summary' => [
                'total' => count($rows),
                'selectable' => count(array_filter($rows, fn (array $row): bool => $row['is_selectable'])),
                'duplicates' => count(array_filter($rows, fn (array $row): bool => $row['is_duplicate'])),
            ],
            'data' => $rows,
        ]);
    }

    /**
     * Konfirmasi impor: hanya baris dengan kunci pada "selected" yang disimpan.
     */
    public function import(
        CustomerImportConfirmRequest $request,
        CustomerImportService $importService,
    ): JsonResponse {
        $router = Router::query()->findOrFail($request->integer('router_id'));
        $options = $this->importOptions($request);

        try {
            $result = $importService->import($router, $options, $request->selectedKeys());
        } catch (MikroTikException $e) {
            return $this->mikrotikError($e);
        }

        return response()->json([
            'message' => $result->summary(),
            'data' => $result->toArray(),
        ], Response::HTTP_CREATED);
    }

    protected function importOptions(CustomerImportPreviewRequest $request): ImportOptions
    {
        return ImportOptions::fromArray([
            'sources' => (array) $request->input('sources', []),
            'dhcp_static_only' => $request->boolean('dhcp_static_only'),
        ]);
    }

    protected function mikrotikError(MikroTikException $e): JsonResponse
    {
        return response()->json([
            'message' => $e->userMessage(),
            'code' => 'mikrotik_unreachable',
        ], Response::HTTP_BAD_GATEWAY);
    }
}
