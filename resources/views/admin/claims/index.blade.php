@extends('layouts.app')

@section('title', 'Klaim ke Super Admin')
@section('heading', 'Klaim Dana ke Super Admin')
@section('subheading', $tenant->name)

@section('content')
    <div class="space-y-4">
        @if ($errors->any())
            <div class="rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="card-overdue p-5">
                <p class="text-[11px] font-semibold tracking-wide text-white/85 uppercase">Belum Diklaim</p>
                <p class="mt-3 text-2xl font-bold text-white">
                    Rp {{ number_format($unclaimed['amount'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-white/85">
                    {{ $unclaimed['count'] }} pembayaran gateway belum masuk klaim
                </p>
            </div>

            <div class="card border-l-4 border-l-success p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Total Klaim</p>
                <p class="mt-3 text-2xl font-bold text-ink">
                    Rp {{ number_format((float) $claims->sum('claimed_amount'), 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">{{ $claims->total() }} klaim tercatat</p>
            </div>
        </div>

        <div class="card p-5">
            <h3 class="card-title">Ajukan Klaim Baru</h3>
            <p class="mt-1 text-xs text-ink-muted">
                Klaim hanya untuk pembayaran <span class="font-semibold text-ink">QRIS / Virtual Account</span>
                yang masuk ke rekening Super Admin. Pembayaran tunai &amp; transfer manual tidak perlu diklaim.
            </p>

            <form method="POST" action="{{ route('admin.claims.preview') }}" class="mt-4 flex flex-wrap items-end gap-2">
                @csrf
                <div>
                    <label for="period_month" class="field-label">Bulan</label>
                    <select id="period_month" name="period_month" class="field-input w-36">
                        @foreach (\App\Models\Invoice::MONTHS as $value => $label)
                            <option value="{{ $value }}" @selected((int) old('period_month', now()->month) === $value)>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="period_year" class="field-label">Tahun</label>
                    <input id="period_year" name="period_year" type="number" min="2000" max="2100"
                           value="{{ old('period_year', now()->year) }}" class="field-input w-28">
                </div>
                <button type="submit" class="btn-accent">Lihat Rincian</button>
            </form>
        </div>

        <div class="card overflow-hidden">
            <div class="card-header flex-col gap-3 sm:flex-row sm:items-center">
                <div>
                    <h3 class="card-title">Riwayat Klaim</h3>
                    <p class="mt-1 text-xs text-ink-muted">Cocokkan dengan mutasi dana gateway yang masuk.</p>
                </div>

                <form method="GET" action="{{ route('admin.claims.index') }}" class="flex gap-2">
                    <select name="status" class="field-input w-40">
                        <option value="">Semua status</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn-ghost !px-3">Filter</button>
                </form>
            </div>

            <div data-datatable-bulk
                 data-action="{{ route('admin.claims.bulk') }}"
                 data-confirm="Hapus permanen klaim yang dipilih? Pembayarannya dilepas agar dapat diklaim ulang.">

                <x-datatable-bulkbar :total="$claims->total()" label="Hapus Klaim" />

                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th class="w-10">
                                    <input type="checkbox" data-check-all
                                           class="size-4 rounded border-line text-accent focus:ring-accent"
                                           aria-label="Pilih semua">
                                </th>
                                <x-th-sort column="claim_number" label="Klaim" />
                                <x-th-sort column="period_year" label="Periode" />
                                <x-th-sort column="claimed_amount" label="Nominal" align="right" />
                                <x-th-sort column="status" label="Status" />
                                <x-th-sort column="requested_at" label="Diajukan" />
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($claims as $claim)
                                @php
                                    $statusClass = match ($claim->status) {
                                        'paid' => 'badge-success',
                                        'approved' => 'badge-warning',
                                        'rejected' => 'badge-danger',
                                        default => 'badge-neutral',
                                    };
                                @endphp
                                <tr>
                                    <td>
                                        @unless ($claim->isPaid())
                                            <input type="checkbox" name="ids[]" value="{{ $claim->getKey() }}"
                                                   data-row-check
                                                   class="size-4 rounded border-line text-accent focus:ring-accent"
                                                   aria-label="Pilih {{ $claim->claim_number }}">
                                        @endunless
                                    </td>
                                    <td>
                                    <a href="{{ route('admin.claims.show', $claim) }}"
                                       class="font-mono text-xs font-semibold text-primary hover:underline">
                                        {{ $claim->claim_number }}
                                    </a>
                                    <p class="text-[11px] text-ink-muted">{{ $claim->payment_count }} pembayaran</p>
                                </td>
                                <td class="text-xs text-ink-muted">{{ $claim->periodLabel() }}</td>
                                <td class="text-right font-semibold">
                                    Rp {{ number_format((float) $claim->claimed_amount, 0, ',', '.') }}
                                </td>
                                <td><span class="{{ $statusClass }}">{{ $claim->statusLabel() }}</span></td>
                                <td class="text-xs text-ink-muted">
                                    {{ $claim->requested_at?->translatedFormat('d M Y H:i') ?? '—' }}
                                </td>
                                <td class="text-right">
                                    <a href="{{ route('admin.claims.show', $claim) }}"
                                       class="btn-ghost !px-3 !py-1.5 text-xs">Detail</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-10 text-center">
                                    <p class="font-semibold text-ink">Belum ada klaim</p>
                                    <p class="mt-1 text-xs text-ink-muted">
                                        Ajukan klaim untuk bulan yang sudah ada pembayaran gateway-nya.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    </table>
                </div>
            </div>

            <x-datatable-footer :paginator="$claims" :per-page="$perPage" :per-page-options="$perPageOptions" />
        </div>
    </div>
@endsection

