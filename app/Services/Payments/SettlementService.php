<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Settlement;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Alur klaim dana payment gateway dari Admin mitra ke Super Admin.
 *
 * Kenapa perlu klaim:
 *   Uang QRIS/VA masuk ke rekening PLATFORM (Super Admin), sementara tagihan
 *   pelanggan sudah dinyatakan lunas oleh sistem. Jadi Super Admin berutang
 *   kepada mitra sebesar dana gateway yang diterima pada bulan tersebut.
 *
 * Pembayaran tunai/transfer manual TIDAK pernah masuk klaim karena uangnya
 * sudah diterima langsung oleh admin/petugas mitra.
 */
class SettlementService
{
    /**
     * Pembayaran gateway lunas, pada bulan tertentu, yang belum diklaim.
     *
     * @return Collection<int, Payment>
     */
    public function eligiblePayments(int $tenantId, int $year, int $month): Collection
    {
        return Payment::query()
            ->forTenant($tenantId)
            ->claimable()
            ->paidInMonth($year, $month)
            ->with(['invoice', 'customer'])
            ->orderBy('paid_at')
            ->get();
    }

    /**
     * Ringkasan yang akan diklaim (dipakai untuk pratinjau sebelum submit).
     *
     * @return array{count: int, amount: float, payments: Collection<int, Payment>}
     */
    public function preview(int $tenantId, int $year, int $month): array
    {
        $payments = $this->eligiblePayments($tenantId, $year, $month);

        return [
            'count' => $payments->count(),
            'amount' => round((float) $payments->sum('amount'), 2),
            'payments' => $payments,
        ];
    }

    /**
     * Admin mitra mengajukan klaim untuk satu periode.
     *
     * Pembayaran langsung ditautkan (settlement_id) supaya tidak bisa diklaim
     * dua kali; tautan dilepas lagi bila klaim ditolak.
     */
    public function create(
        Tenant $tenant,
        int $year,
        int $month,
        ?User $requester = null,
        ?string $notes = null,
    ): Settlement {
        $periodLabel = $this->periodLabel($year, $month);

        $existing = Settlement::query()
            ->forTenant($tenant->getKey())
            ->period($year, $month)
            ->open()
            ->exists();

        if ($existing) {
            throw SettlementException::alreadyOpen($periodLabel);
        }

        $preview = $this->preview((int) $tenant->getKey(), $year, $month);

        if ($preview['count'] === 0) {
            throw SettlementException::nothingToClaim($periodLabel);
        }

        return DB::transaction(function () use ($tenant, $year, $month, $requester, $notes, $preview): Settlement {
            $settlement = Settlement::query()->create([
                'tenant_id' => $tenant->getKey(),
                'claim_number' => Settlement::generateNumber($tenant, $year, $month),
                'period_month' => $month,
                'period_year' => $year,
                'claimed_amount' => $preview['amount'],
                'payment_count' => $preview['count'],
                'status' => Settlement::STATUS_SUBMITTED,
                'requested_by' => $requester?->getKey(),
                'requested_at' => now(),
                'notes' => $notes,
            ]);

            Payment::query()
                ->whereIn('id', $preview['payments']->pluck('id'))
                ->update(['settlement_id' => $settlement->getKey(), 'updated_at' => now()]);

            return $settlement;
        });
    }

    /**
     * Super Admin menyetujui klaim.
     */
    public function approve(Settlement $settlement, ?User $reviewer = null): Settlement
    {
        if ($settlement->status !== Settlement::STATUS_SUBMITTED) {
            throw SettlementException::notSubmitted();
        }

        $settlement->forceFill([
            'status' => Settlement::STATUS_APPROVED,
            'reviewed_by' => $reviewer?->getKey(),
            'reviewed_at' => now(),
            'rejection_reason' => null,
        ])->save();

        return $settlement;
    }

    /**
     * Super Admin menandai dana sudah ditransfer ke rekening mitra.
     */
    public function markPaid(
        Settlement $settlement,
        ?User $reviewer = null,
        ?string $reference = null,
        ?UploadedFile $proof = null,
    ): Settlement {
        if ($settlement->status !== Settlement::STATUS_APPROVED) {
            throw SettlementException::notApproved();
        }

        $proofPath = $settlement->proof_path;

        if ($proof instanceof UploadedFile) {
            $proofPath = (string) $proof->store('settlement-proofs/'.$settlement->tenant_id, 'local');
        }

        $settlement->forceFill([
            'status' => Settlement::STATUS_PAID,
            'reviewed_by' => $reviewer?->getKey() ?? $settlement->reviewed_by,
            'reviewed_at' => $settlement->reviewed_at ?? now(),
            'paid_at' => now(),
            'transfer_reference' => $reference ?? $settlement->transfer_reference,
            'proof_path' => $proofPath,
        ])->save();

        return $settlement;
    }

    /**
     * Super Admin menolak klaim; pembayaran dilepas agar dapat diklaim ulang.
     */
    public function reject(Settlement $settlement, string $reason, ?User $reviewer = null): Settlement
    {
        if (! $settlement->isOpen()) {
            throw SettlementException::alreadyFinalized();
        }

        return DB::transaction(function () use ($settlement, $reason, $reviewer): Settlement {
            $settlement->forceFill([
                'status' => Settlement::STATUS_REJECTED,
                'reviewed_by' => $reviewer?->getKey(),
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ])->save();

            Payment::query()
                ->where('settlement_id', $settlement->getKey())
                ->update(['settlement_id' => null, 'updated_at' => now()]);

            return $settlement;
        });
    }

    /**
     * Hapus bukti transfer klaim dari disk privat.
     */
    public function deleteProof(?string $path): void
    {
        if ($path !== null && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * Dana gateway yang sudah masuk tetapi BELUM diklaim mitra.
     *
     * @return array{amount: float, count: int}
     */
    public function unclaimedTotal(int $tenantId): array
    {
        $query = Payment::query()->forTenant($tenantId)->claimable();

        return [
            'amount' => round((float) (clone $query)->sum('amount'), 2),
            'count' => (clone $query)->count(),
        ];
    }

    /**
     * Ringkasan kewajiban platform terhadap seluruh mitra (Super Admin).
     *
     * @return array{unclaimed: float, claimed_open: float, paid: float, tenants: int}
     */
    public function platformSummary(): array
    {
        return [
            'unclaimed' => round((float) Payment::query()->withoutTenantScope()->claimable()->sum('amount'), 2),
            'claimed_open' => round((float) Settlement::query()->withoutTenantScope()->open()->sum('claimed_amount'), 2),
            'paid' => round((float) Settlement::query()->withoutTenantScope()
                ->status(Settlement::STATUS_PAID)
                ->sum('claimed_amount'), 2),
            'tenants' => Settlement::query()->withoutTenantScope()
                ->open()
                ->distinct()
                ->count('tenant_id'),
        ];
    }

    public function periodLabel(int $year, int $month): string
    {
        return (Invoice::MONTHS[$month] ?? $month).' '.$year;
    }
}
