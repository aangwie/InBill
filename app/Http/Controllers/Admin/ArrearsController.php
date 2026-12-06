<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesDataTable;
use App\Http\Controllers\Admin\Concerns\PurgesRecords;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\Billing\ArrearsService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Laporan akumulasi tunggakan.
 *
 * Admin/Petugas melihat mitranya sendiri; Super Admin melihat gabungan
 * seluruh mitra (kolom mitra ditampilkan).
 */
class ArrearsController extends Controller
{
    use HandlesDataTable, PurgesRecords;

    public function index(Request $request, ArrearsService $arrears): View
    {
        $tenant = app(TenantContext::class)->tenant();

        $search = trim((string) $request->query('search', ''));
        $perPage = $this->perPage($request);

        [$sort, $dir] = $this->sortParams(
            $request,
            ['name', 'internet_number', 'amount'],
            'amount',
            'desc',
        );

        $rows = $tenant !== null
            ? $arrears->reportForTenant((int) $tenant->getKey())
            : $arrears->reportForAllTenants();

        $filtered = $rows
            ->when($search !== '', fn ($collection) => $collection->filter(
                fn (array $row): bool => str_contains(mb_strtolower((string) $row['name']), mb_strtolower($search))
                    || str_contains(mb_strtolower((string) $row['internet_number']), mb_strtolower($search))
                    || str_contains(mb_strtolower((string) ($row['whatsapp'] ?? '')), mb_strtolower($search))
            ))
            ->sortBy($sort, SORT_REGULAR, $dir === 'desc')
            ->values();

        // Slice data: laporan tetap dipotong per halaman seperti tabel lain.
        $page = max(1, (int) $request->query('page', 1));

        $paginated = new LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('admin.arrears.index', [
            'rows' => $paginated,
            'tenant' => $tenant,
            'total' => (float) $filtered->sum('amount'),
            'search' => $search,
            'canManage' => $tenant !== null,
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions,
        ]);
    }

    /**
     * Hapus tunggakan pelanggan terpilih (permanen).
     *
     * Tunggakan bukan tabel tersendiri: nilainya berasal dari invoice yang
     * masih terbuka. Menghapus baris tunggakan berarti menghapus invoice
     * terbuka pelanggan tersebut (invoice lunas tidak disentuh).
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        if (app(TenantContext::class)->tenant() === null) {
            abort(403, 'Aksi ini harus dilakukan sebagai admin mitra.');
        }

        $ids = $this->selectedIds($request);

        if ($ids === []) {
            return back()->withErrors(['bulk' => 'Pilih minimal satu pelanggan untuk dihapus tunggakannya.']);
        }

        $deleted = 0;

        DB::transaction(function () use ($ids, &$deleted): void {
            $invoices = Invoice::query()
                ->whereIn('customer_id', $ids)
                ->outstanding()
                ->get();

            foreach ($invoices as $invoice) {
                $invoice->payments()->forceDelete();
                $this->purge($invoice);
                $deleted++;
            }
        });

        $customers = Customer::query()->whereIn('id', $ids)->count();

        return back()->with('status', sprintf(
            'Tunggakan %d pelanggan dihapus permanen (%d tagihan terbuka).',
            $customers,
            $deleted,
        ));
    }
}
