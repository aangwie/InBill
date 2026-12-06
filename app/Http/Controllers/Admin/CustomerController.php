<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\MikroTikException;
use App\Http\Controllers\Admin\Concerns\HandlesDataTable;
use App\Http\Controllers\Admin\Concerns\PurgesRecords;
use App\Http\Controllers\Admin\Concerns\RequiresTenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApplyPackageRequest;
use App\Http\Requests\Admin\CustomerImportConfirmRequest;
use App\Http\Requests\Admin\CustomerImportPreviewRequest;
use App\Http\Requests\Admin\CustomerRequest;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Router;
use App\Services\Customers\InternetNumberGenerator;
use App\Services\MikroTik\CustomerImportService;
use App\Services\MikroTik\ImportOptions;
use App\Support\InternetNumber;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerController extends Controller
{
    use HandlesDataTable, PurgesRecords, RequiresTenantContext;

    public function index(Request $request): View
    {
        $context = app(TenantContext::class);

        $search = trim((string) $request->query('search', ''));
        $service = (string) $request->query('service', '');
        $status = (string) $request->query('status', '');
        $routerId = (int) $request->query('router_id', 0);
        $perPage = $this->perPage($request);

        [$sort, $dir] = $this->sortParams(
            $request,
            ['name', 'internet_number', 'package_name', 'monthly_fee', 'status', 'mikrotik_service_type', 'created_at'],
            'name',
            'asc',
        );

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
            ->orderBy($sort, $dir)
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.customers.index', [
            'customers' => $customers,
            'routers' => Router::query()->orderBy('name')->get(),
            'packages' => Package::query()->active()->orderBy('monthly_fee')->get(),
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
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions,
        ]);
    }

    public function create(): View
    {
        $tenant = $this->requireTenantContext();

        // Nomor acak berikutnya dihitung sekali agar saran & isian input konsisten.
        $suggested = app(InternetNumberGenerator::class)->random($tenant);

        return view('admin.customers.form', [
            'customer' => new Customer([
                'status' => Customer::STATUS_ACTIVE,
                'mikrotik_service_type' => Customer::SERVICE_PPP,
                'monthly_fee' => 0,
            ]),
            'routers' => Router::query()->orderBy('name')->get(),
            'packages' => Package::query()->active()->orderBy('monthly_fee')->get(),
            'serviceTypes' => Customer::SERVICE_TYPES,
            'statuses' => Customer::STATUSES,
            'numberPrefix' => $tenant->numberPrefix(),
            'suggestedNumber' => $suggested,
            // Isian input = 8 digit saja (kode mitra tampil terpisah).
            'numberDigits' => InternetNumber::inputDigits($suggested),
        ]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $tenant = $this->requireTenantContext();

        $data = $request->validated();

        // Kosong → nomor dibangkitkan otomatis oleh model.
        if (InternetNumber::digitsOnly((string) ($data['internet_number'] ?? '')) === '') {
            unset($data['internet_number']);
        }

        $customer = Customer::query()->create([
            ...$data,
            'tenant_id' => $tenant->getKey(),
        ]);

        return redirect()
            ->route('admin.customers.index')
            ->with('status', 'Pelanggan "'.$customer->name.'" ('.$customer->internetNumberLabel().') berhasil ditambahkan.');
    }

    public function edit(Customer $customer): View
    {
        $tenant = $this->requireTenantContext();

        return view('admin.customers.form', [
            'customer' => $customer,
            'routers' => Router::query()->orderBy('name')->get(),
            'packages' => Package::query()->active()->orderBy('monthly_fee')->get(),
            'serviceTypes' => Customer::SERVICE_TYPES,
            'statuses' => Customer::STATUSES,
            'numberPrefix' => $tenant->numberPrefix(),
            'suggestedNumber' => null,
            'numberDigits' => InternetNumber::inputDigits($customer->internet_number),
        ]);
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->requireTenantContext();

        $data = $request->validated();

        // Nomor dikosongkan saat mengubah data lain → nomor lama dipertahankan.
        if (InternetNumber::digitsOnly((string) ($data['internet_number'] ?? '')) === '') {
            unset($data['internet_number']);
        }

        $customer->update($data);

        return redirect()
            ->route('admin.customers.index')
            ->with('status', 'Pelanggan "'.$customer->name.'" berhasil diperbarui.');
    }

    /**
     * Saran nomor internet berikutnya untuk tombol "Generate" pada form.
     *
     * Angka 8 digit dibangkitkan **acak** dan dijamin belum dipakai pelanggan
     * mitra ini (maupun mitra lain), sehingga tombol Generate berulang kali
     * menghasilkan nomor berbeda.
     */
    public function numberSuggestion(): JsonResponse
    {
        $tenant = $this->requireTenantContext();

        $number = app(InternetNumberGenerator::class)->random($tenant);

        return response()->json([
            'number' => $number,
            'code' => $tenant->numberPrefix(),
            'digits' => InternetNumber::inputDigits($number),
        ]);
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        $this->requireTenantContext();

        // Cascade di model: seluruh tagihan (termasuk tunggakan) dan riwayat
        // pembayaran pelanggan ini ikut terhapus otomatis.
        $customer->delete();

        return redirect()
            ->route('admin.customers.index')
            ->with('status', 'Pelanggan "'.$customer->name.'" beserta seluruh tagihan & riwayat pembayarannya dihapus.');
    }

    /**
     * Hapus massal pelanggan (permanen).
     *
     * Berbeda dengan hapus satuan (soft delete), aksi massal menghapus
     * pelanggan langsung dari database. Cascade model tetap berjalan sehingga
     * seluruh tagihan, tunggakan, dan riwayat pembayarannya ikut terhapus.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->requireTenantContext();

        $ids = $this->selectedIds($request);

        if ($ids === []) {
            return back()->withErrors(['bulk' => 'Pilih minimal satu pelanggan untuk dihapus.']);
        }

        $customers = Customer::query()->whereIn('id', $ids)->get();

        $invoiceCount = 0;
        $paymentCount = 0;

        DB::transaction(function () use ($customers, &$invoiceCount, &$paymentCount): void {
            foreach ($customers as $customer) {
                $invoiceCount += $customer->invoices()->count();
                $paymentCount += $customer->payments()->count();

                $this->purge($customer);
            }
        });

        return back()->with('status', sprintf(
            '%d pelanggan dihapus permanen beserta %d tagihan dan %d riwayat pembayaran.',
            $customers->count(),
            $invoiceCount,
            $paymentCount,
        ));
    }

    /**
     * Terapkan paket internet (nama + harga) ke pelanggan yang dicentang.
     *
     * Dipakai setelah impor dari MikroTik: pelanggan hasil impor belum punya
     * harga, sehingga admin dapat mencentang barisnya lalu menerapkan paket
     * sekaligus. Harga paket menjadi acuan tagihan bulanan berikutnya.
     */
    public function applyPackage(ApplyPackageRequest $request): RedirectResponse
    {
        $this->requireTenantContext();

        $package = Package::query()->findOrFail($request->integer('package_id'));
        $ids = $this->selectedIds($request);

        $customers = Customer::query()->whereIn('id', $ids)->get();

        if ($customers->isEmpty()) {
            return back()->withErrors(['bulk' => 'Pelanggan yang dipilih tidak ditemukan pada mitra Anda.']);
        }

        DB::transaction(function () use ($customers, $package): void {
            foreach ($customers as $customer) {
                $customer->applyPackage($package);
            }
        });

        return back()->with('status', sprintf(
            'Paket "%s" (%s) diterapkan ke %d pelanggan.',
            $package->name,
            $package->priceLabel(),
            $customers->count(),
        ));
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
            'packages' => Package::query()->active()->orderBy('monthly_fee')->get(),
            'selectableCount' => count(array_filter($rows, fn (array $row): bool => $row['is_selectable'])),
            'duplicateCount' => count(array_filter($rows, fn (array $row): bool => $row['is_duplicate'])),
            'matchedCount' => count(array_filter($rows, fn (array $row): bool => $row['package_match_id'] !== null)),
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

        // Paket default opsional: bila dipilih, seluruh baris memakai paket ini;
        // bila kosong, paket dicocokkan otomatis dari profil RouterOS.
        $package = $request->filled('package_id')
            ? Package::query()->find($request->integer('package_id'))
            : null;

        try {
            $result = $importService->import($router, $options, $request->selectedKeys(), $package);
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
