<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesDataTable;
use App\Http\Controllers\Admin\Concerns\PurgesRecords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettlementReviewRequest;
use App\Models\Payment;
use App\Models\Settlement;
use App\Models\Tenant;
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
 * Peninjauan klaim mitra oleh Super Admin (pemilik rekening gateway).
 *
 * Super Admin melihat seluruh klaim lintas mitra, menyetujui, menandai sudah
 * ditransfer, atau menolak (pembayaran otomatis dilepas untuk diklaim ulang).
 */
class SettlementReviewController extends Controller
{
    use HandlesDataTable, PurgesRecords;

    public function index(Request $request, SettlementService $settlements): View
    {
        $status = (string) $request->query('status', '');
        $tenantId = (int) $request->query('tenant_id', 0);
        $perPage = $this->perPage($request, 20);

        [$sort, $dir] = $this->sortParams(
            $request,
            ['claim_number', 'period_year', 'period_month', 'claimed_amount', 'status', 'requested_at'],
            'requested_at',
            'desc',
        );

        $claims = Settlement::query()
            ->withoutTenantScope()
            ->with(['tenant', 'requester', 'reviewer'])
            ->when(
                in_array($status, array_keys(Settlement::STATUSES), true),
                fn (Builder $query) => $query->where('status', $status)
            )
            ->when($tenantId > 0, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->orderBy($sort, $dir)
            ->paginate($perPage)
            ->withQueryString();

        // Dana gateway yang sudah masuk tetapi belum diklaim, per mitra.
        $unclaimedPerTenant = Payment::query()
            ->withoutTenantScope()
            ->claimable()
            ->selectRaw('tenant_id, SUM(amount) as amount, COUNT(*) as payments')
            ->groupBy('tenant_id')
            ->get()
            ->keyBy('tenant_id');

        return view('admin.settlements.review', [
            'claims' => $claims,
            'status' => $status,
            'statuses' => Settlement::STATUSES,
            'tenantId' => $tenantId,
            'tenants' => Tenant::query()->orderBy('name')->get(),
            'summary' => $settlements->platformSummary(),
            'unclaimedPerTenant' => $unclaimedPerTenant,
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions,
        ]);
    }

    /**
     * Hapus massal klaim (permanen) oleh Super Admin.
     *
     * Pembayaran yang tertaut dilepas kembali agar dapat diklaim ulang oleh
     * mitra. Klaim berstatus "Sudah Ditransfer" dilindungi karena merupakan
     * bukti pembayaran platform.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $ids = $this->selectedIds($request);

        if ($ids === []) {
            return back()->withErrors(['bulk' => 'Pilih minimal satu klaim untuk dihapus.']);
        }

        $claims = Settlement::query()->withoutTenantScope()->whereIn('id', $ids)->get();

        $deleted = 0;
        $blocked = 0;

        DB::transaction(function () use ($claims, &$deleted, &$blocked): void {
            foreach ($claims as $claim) {
                if ($claim->isPaid()) {
                    $blocked++;

                    continue;
                }

                Payment::query()
                    ->withoutTenantScope()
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

    public function show(Settlement $settlement): View
    {
        $settlement->load(['payments.customer', 'payments.invoice', 'tenant', 'requester', 'reviewer']);

        return view('admin.settlements.review-show', [
            'claim' => $settlement,
        ]);
    }

    /**
     * Setujui / tolak / tandai sudah ditransfer.
     */
    public function review(
        SettlementReviewRequest $request,
        Settlement $settlement,
        SettlementService $settlements,
    ): RedirectResponse {
        $action = (string) $request->input('action');

        try {
            match ($action) {
                'approve' => $settlements->approve($settlement, $request->user()),
                'reject' => $settlements->reject(
                    $settlement,
                    (string) $request->input('rejection_reason'),
                    $request->user()
                ),
                'pay' => $settlements->markPaid(
                    $settlement,
                    $request->user(),
                    $request->input('transfer_reference'),
                    $request->file('proof')
                ),
            };
        } catch (SettlementException $e) {
            return back()->withErrors(['settlement' => $e->getMessage()]);
        }

        $message = match ($action) {
            'approve' => 'Klaim '.$settlement->claim_number.' disetujui.',
            'reject' => 'Klaim '.$settlement->claim_number.' ditolak. Pembayaran dilepas untuk diklaim ulang.',
            default => 'Klaim '.$settlement->claim_number.' ditandai sudah ditransfer ke mitra.',
        };

        return redirect()
            ->route('admin.settlements.review.show', $settlement)
            ->with('status', $message);
    }

    /**
     * Unduh bukti transfer yang diunggah Super Admin.
     */
    public function downloadProof(Settlement $settlement): StreamedResponse
    {
        abort_if($settlement->proof_path === null, 404, 'Klaim ini belum memiliki bukti transfer.');

        $disk = Storage::disk('local');

        abort_unless($disk->exists($settlement->proof_path), 404, 'Berkas bukti transfer tidak ditemukan.');

        $extension = pathinfo($settlement->proof_path, PATHINFO_EXTENSION);

        return $disk->download($settlement->proof_path, 'klaim-'.$settlement->claim_number.'.'.$extension);
    }
}
