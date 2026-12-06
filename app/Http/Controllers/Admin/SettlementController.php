<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesDataTable;
use App\Http\Controllers\Admin\Concerns\PurgesRecords;
use App\Http\Controllers\Admin\Concerns\RequiresTenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettlementRequest;
use App\Models\Payment;
use App\Models\Settlement;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\SettlementException;
use App\Services\Payments\SettlementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Klaim Admin mitra kepada Super Admin atas dana payment gateway.
 *
 * Admin hanya melihat klaim miliknya sendiri (global scope tenant aktif).
 */
class SettlementController extends Controller
{
    use HandlesDataTable, PurgesRecords, RequiresTenantContext;

    public function index(Request $request, SettlementService $settlements): View
    {
        $tenant = $this->requireTenantContext();

        $status = (string) $request->query('status', '');
        $perPage = $this->perPage($request);

        [$sort, $dir] = $this->sortParams(
            $request,
            ['claim_number', 'period_year', 'period_month', 'claimed_amount', 'status', 'requested_at'],
            'requested_at',
            'desc',
        );

        $claims = Settlement::query()
            ->with(['requester', 'reviewer'])
            ->when(
                in_array($status, array_keys(Settlement::STATUSES), true),
                fn (Builder $query) => $query->where('status', $status)
            )
            ->orderBy($sort, $dir)
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.claims.index', [
            'claims' => $claims,
            'status' => $status,
            'statuses' => Settlement::STATUSES,
            'tenant' => $tenant,
            'unclaimed' => $settlements->unclaimedTotal((int) $tenant->getKey()),
            'gatewayReady' => app(GatewayManager::class)->isConfigured(),
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions,
        ]);
    }

    /**
     * Hapus massal klaim (permanen).
     *
     * Pembayaran yang tertaut dilepas kembali (settlement_id = null) agar dana
     * gateway tidak "hilang" dari perhitungan dan dapat diklaim ulang.
     * Klaim yang sudah ditransfer tidak boleh dihapus (sudah menjadi bukti kas).
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->requireTenantContext();

        $ids = $this->selectedIds($request);

        if ($ids === []) {
            return back()->withErrors(['bulk' => 'Pilih minimal satu klaim untuk dihapus.']);
        }

        $claims = Settlement::query()->whereIn('id', $ids)->get();

        $deleted = 0;
        $blocked = 0;

        DB::transaction(function () use ($claims, &$deleted, &$blocked): void {
            foreach ($claims as $claim) {
                if ($claim->isPaid()) {
                    $blocked++;

                    continue;
                }

                Payment::query()
                    ->where('settlement_id', $claim->getKey())
                    ->update(['settlement_id' => null, 'updated_at' => now()]);

                $this->purge($claim);
                $deleted++;
            }
        });

        $message = $deleted.' klaim dihapus permanen dan pembayarannya dilepas untuk diklaim ulang.';

        if ($blocked > 0) {
            $message .= ' '.$blocked.' klaim dilewati karena sudah ditransfer.';
        }

        return back()->with('status', $message);
    }

    /**
     * Pratinjau: daftar pembayaran gateway yang akan masuk klaim.
     */
    public function preview(SettlementRequest $request, SettlementService $settlements): View
    {
        $tenant = $this->requireTenantContext();

        $year = (int) $request->integer('period_year');
        $month = (int) $request->integer('period_month');

        $preview = $settlements->preview((int) $tenant->getKey(), $year, $month);

        return view('admin.claims.preview', [
            'tenant' => $tenant,
            'year' => $year,
            'month' => $month,
            'periodLabel' => $settlements->periodLabel($year, $month),
            'preview' => $preview,
        ]);
    }

    /**
     * Ajukan klaim (pembayaran langsung ditautkan agar tidak dobel).
     */
    public function store(SettlementRequest $request, SettlementService $settlements): RedirectResponse
    {
        $tenant = $this->requireTenantContext();

        $year = (int) $request->integer('period_year');
        $month = (int) $request->integer('period_month');

        try {
            $claim = $settlements->create($tenant, $year, $month, $request->user(), $request->input('notes'));
        } catch (SettlementException $e) {
            return redirect()
                ->route('admin.claims.index')
                ->withErrors(['settlement' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.claims.show', $claim)
            ->with('status', sprintf(
                'Klaim %s untuk %s diajukan sebesar Rp %s dan menunggu peninjauan Super Admin.',
                $claim->claim_number,
                $claim->periodLabel(),
                number_format((float) $claim->claimed_amount, 0, ',', '.')
            ));
    }

    public function show(Settlement $settlement): View
    {
        $this->requireTenantContext();

        $settlement->load(['payments.customer', 'payments.invoice', 'requester', 'reviewer', 'tenant']);

        return view('admin.claims.show', [
            'claim' => $settlement,
        ]);
    }

    /**
     * Unduh bukti transfer dari Super Admin (disk privat).
     */
    public function downloadProof(Settlement $settlement): StreamedResponse
    {
        $this->requireTenantContext();

        abort_if($settlement->proof_path === null, 404, 'Klaim ini belum memiliki bukti transfer.');

        $disk = Storage::disk('local');

        abort_unless($disk->exists($settlement->proof_path), 404, 'Berkas bukti transfer tidak ditemukan.');

        $extension = pathinfo($settlement->proof_path, PATHINFO_EXTENSION);

        return $disk->download($settlement->proof_path, 'klaim-'.$settlement->claim_number.'.'.$extension);
    }
}
