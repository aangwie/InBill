@extends('layouts.app')

@section('title', 'Klaim Mitra')
@section('heading', 'Klaim Mitra')
@section('subheading', 'Dana payment gateway yang masuk ke platform')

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

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card border-l-4 border-l-accent p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Belum Diklaim</p>
                <p class="mt-3 text-2xl font-bold text-ink">
                    Rp {{ number_format($summary['unclaimed'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">Dana gateway lunas, klaim belum diajukan</p>
            </div>

            <div class="card border-l-4 border-l-primary p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Klaim Berjalan</p>
                <p class="mt-3 text-2xl font-bold text-primary">
                    Rp {{ number_format($summary['claimed_open'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">{{ $summary['tenants'] }} mitra menunggu peninjauan</p>
            </div>

            <div class="card border-l-4 border-l-success p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Sudah Ditransfer</p>
                <p class="mt-3 text-2xl font-bold text-success">
                    Rp {{ number_format($summary['paid'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">Total kewajiban yang sudah dibayar</p>
            </div>

            <div class="card border-l-4 border-l-line p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Dana Per Mitra</p>
                <p class="mt-3 text-2xl font-bold text-ink">{{ $unclaimedPerTenant->count() }}</p>
                <p class="mt-1 text-xs text-ink-muted">Mitra dengan dana belum diklaim</p>
            </div>
        </div>

        @if ($unclaimedPerTenant->isNotEmpty())
            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Dana Gateway Belum Diklaim</h3>
                        <p class="mt-1 text-xs text-ink-muted">
                            Saldo platform yang masih menjadi hak mitra.
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Mitra</th>
                                <th class="text-right">Transaksi</th>
                                <th class="text-right">Nominal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($unclaimedPerTenant as $tenantId => $row)
                                @php
                                    $mitra = $tenants->firstWhere('id', $tenantId);
                                @endphp
                                <tr>
                                    <td class="font-semibold text-ink">{{ $mitra?->name ?? 'Mitra #'.$tenantId }}</td>
                                    <td class="text-right">{{ $row->payments }}</td>
                                    <td class="text-right font-semibold text-primary">
                                        Rp {{ number_format((float) $row->amount, 0, ',', '.') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="card overflow-hidden">
            <div class="card-header flex-col gap-3 lg:flex-row lg:items-center">
                <div>
                    <h3 class="card-title">Daftar Klaim</h3>
                    <p class="mt-1 text-xs text-ink-muted">{{ $claims->total() }} klaim ditemukan</p>
                </div>

                <form method="GET" action="{{ route('admin.settlements.review.index') }}" class="flex flex-wrap gap-2">
                    <select name="tenant_id" class="field-input w-44">
                        <option value="0">Semua mitra</option>
                        @foreach ($tenants as $mitra)
                            <option value="{{ $mitra->getKey() }}" @selected($tenantId === $mitra->getKey())>
                                {{ $mitra->name }}
                            </option>
                        @endforeach
                    </select>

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
                 data-action="{{ route('admin.settlements.review.bulk') }}"
                     data-confirm="Hapus permanen klaim yang dipilih? Pembayarannya dilepas agar mitra dapat mengajukan ulang.">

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
                                <th>Mitra</th>
                                <x-th-sort column="period_year" label="Periode" />
                                <x-th-sort column="claimed_amount" label="Nominal" align="right" />
                                <x-th-sort column="status" label="Status" />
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
                                    <a href="{{ route('admin.settlements.review.show', $claim) }}"
                                       class="font-mono text-xs font-semibold text-primary hover:underline">
                                        {{ $claim->claim_number }}
                                    </a>
                                    <p class="text-[11px] text-ink-muted">{{ $claim->payment_count }} pembayaran</p>
                                </td>
                                <td class="text-sm text-ink">{{ $claim->tenant?->name ?? '—' }}</td>
                                <td class="text-xs text-ink-muted">{{ $claim->periodLabel() }}</td>
                                <td class="text-right font-semibold">
                                    Rp {{ number_format((float) $claim->claimed_amount, 0, ',', '.') }}
                                </td>
                                <td><span class="{{ $statusClass }}">{{ $claim->statusLabel() }}</span></td>
                                <td class="text-right">
                                    <a href="{{ route('admin.settlements.review.show', $claim) }}"
                                       class="btn-ghost !px-3 !py-1.5 text-xs">Tinjau</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-10 text-center">
                                    <p class="font-semibold text-ink">Belum ada klaim masuk</p>
                                    <p class="mt-1 text-xs text-ink-muted">
                                        Klaim akan muncul di sini setelah admin mitra mengajukannya.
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

