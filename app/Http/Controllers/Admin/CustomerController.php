<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\MikroTikException;
use App\Http\Controllers\Admin\Concerns\RequiresTenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CustomerImportConfirmRequest;
use App\Http\Requests\Admin\CustomerImportPreviewRequest;
use App\Http\Requests\Admin\CustomerRequest;
use App\Models\Customer;
use App\Models\Router;
use App\Services\MikroTik\CustomerImportService;
use App\Services\MikroTik\ImportOptions;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    use RequiresTenantContext;

    public function index(Request $request): View
    {
        $context = app(TenantContext::class);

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
            ->paginate(15)
            ->withQueryString();

        return view('admin.customers.index', [
            'customers' => $customers,
            'routers' => Router::query()->orderBy('name')->get(),
            'search' => $search,
            'service' => $service,
            'status' => $status,
            'routerId' => $routerId,
            'serviceTypes' => Customer::SERVICE_TYPES,
            'statuses' => Customer::STATUSES,
            'summary' => [
                'total' => Customer::query()->count(),
                'active' => Customer::query()->active()->count(),
                'isolated' => Customer::query()->where('status', Customer::STATUS_ISOLATED)->count(),
            ],
            'canManage' => $context->hasTenant(),
            'importMessages' => session('import_messages', []),
        ]);
    }

    public function create(): View
    {
        $this->requireTenantContext();

        return view('admin.customers.form', [
            'customer' => new Customer([
                'status' => Customer::STATUS_ACTIVE,
                'mikrotik_service_type' => Customer::SERVICE_PPP,
                'monthly_fee' => 0,
            ]),
            'routers' => Router::query()->orderBy('name')->get(),
            'serviceTypes' => Customer::SERVICE_TYPES,
            'statuses' => Customer::STATUSES,
        ]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $tenant = $this->requireTenantContext();

        $customer = Customer::query()->create([
            ...$request->validated(),
            'tenant_id' => $tenant->getKey(),
        ]);

        return redirect()
            ->route('admin.customers.index')
            ->with('status', 'Pelanggan "'.$customer->name.'" berhasil ditambahkan.');
    }

    public function edit(Customer $customer): View
    {
        $this->requireTenantContext();

        return view('admin.customers.form', [
            'customer' => $customer,
            'routers' => Router::query()->orderBy('name')->get(),
            'serviceTypes' => Customer::SERVICE_TYPES,
            'statuses' => Customer::STATUSES,
        ]);
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->requireTenantContext();

        $customer->update($request->validated());

        return redirect()
            ->route('admin.customers.index')
            ->with('status', 'Pelanggan "'.$customer->name.'" berhasil diperbarui.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        $this->requireTenantContext();

        $customer->delete();

        return redirect()
            ->route('admin.customers.index')
            ->with('status', 'Pelanggan "'.$customer->name.'" dihapus.');
    }

    /**
     * Langkah 1 wizard impor: pilih router + centang sumber data.
     */
    public function importForm(): View
    {
        $tenant = $this->requireTenantContext();

        return view('admin.customers.import', [
            'tenant' => $tenant,
            'routers' => Router::query()->active()->orderBy('name')->get(),
            'serviceTypes' => Customer::SERVICE_TYPES,
            'lastOptions' => session('import_options', []),
        ]);
    }

    /**
     * Langkah 2 wizard impor: pratinjau + penanda duplikat.
     */
    public function importPreview(
        CustomerImportPreviewRequest $request,
        CustomerImportService $importService,
    ): View|RedirectResponse {
        $router = Router::query()->findOrFail($request->integer('router_id'));
        $options = $this->importOptions($request);

        try {
            $rows = $importService->preview($router, $options);
        } catch (MikroTikException $e) {
            return redirect()
                ->route('admin.customers.import')
                ->withInput()
                ->with('import_options', $options->toArray())
                ->withErrors(['router_id' => $e->userMessage()]);
        }

        return view('admin.customers.import-preview', [
            'router' => $router,
            'options' => $options,
            'rows' => $rows,
            'selectableCount' => count(array_filter($rows, fn (array $row): bool => $row['is_selectable'])),
            'duplicateCount' => count(array_filter($rows, fn (array $row): bool => $row['is_duplicate'])),
        ]);
    }

    /**
     * Langkah 3 wizard impor: simpan baris yang dicentang.
     */
    public function importConfirm(
        CustomerImportConfirmRequest $request,
        CustomerImportService $importService,
    ): RedirectResponse {
        $router = Router::query()->findOrFail($request->integer('router_id'));
        $options = $this->importOptions($request);

        try {
            $result = $importService->import($router, $options, $request->selectedKeys());
        } catch (MikroTikException $e) {
            return redirect()
                ->route('admin.customers.import')
                ->withInput()
                ->with('import_options', $options->toArray())
                ->withErrors(['router_id' => $e->userMessage()]);
        }

        return redirect()
            ->route('admin.customers.index')
            ->with('status', $result->summary())
            ->with('import_messages', $result->messages);
    }

    protected function importOptions(CustomerImportPreviewRequest $request): ImportOptions
    {
        return ImportOptions::fromArray([
            'sources' => (array) $request->input('sources', []),
            'dhcp_static_only' => $request->boolean('dhcp_static_only'),
        ]);
    }
}
