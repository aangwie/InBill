@extends('layouts.app')

@section('title', 'Pembayaran')
@section('heading', 'Pembayaran')
@section('subheading', $tenant?->name ?? 'Seluruh mitra')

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
            <div class="card border-l-4 border-l-success p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Kas Masuk Bulan Ini</p>
                <p class="mt-3 text-2xl font-bold text-success">
                    Rp {{ number_format($summary['paid_this_month'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">Tunai + transfer + gateway</p>
            </div>

            <div class="card border-l-4 border-l-accent p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Menunggu Pembayaran</p>
                <p class="mt-3 text-2xl font-bold text-ink">
                    Rp {{ number_format($summary['pending'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">QRIS / VA belum dibayar</p>
            </div>

            <div class="card border-l-4 border-l-line p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Tunai</p>
                <p class="mt-3 text-2xl font-bold text-ink">
                    Rp {{ number_format($summary['cash'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">Diterima petugas</p>
            </div>

            <div class="card border-l-4 border-l-primary p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Transfer / Gateway</p>
                <p class="mt-3 text-2xl font-bold text-primary">
                    Rp {{ number_format($summary['transfer'] + $summary['gateway'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">
                    Transfer Rp {{ number_format($summary['transfer'], 0, ',', '.') }}
                    &middot; Gateway Rp {{ number_format($summary['gateway'], 0, ',', '.') }}
                </p>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="card-header flex-col gap-3 lg:flex-row lg:items-center">
                <div>
                    <h3 class="card-title">Riwayat Pembayaran</h3>
                    <p class="mt-1 text-xs text-ink-muted">{{ $payments->total() }} transaksi ditemukan</p>
                </div>

                <form method="GET" action="{{ route('admin.payments.index') }}" class="flex flex-wrap gap-2">
                    <input type="search" name="search" value="{{ $search }}" class="field-input sm:w-56"
                           placeholder="Cari nomor bayar / pelanggan / invoice">

                    <select name="method" class="field-input sm:w-40">
                        <option value="">Semua metode</option>
                        @foreach ($methods as $value => $label)
                            <option value="{{ $value }}" @selected($method === $value)>{{ $label }}</option>
                        @endforeach
                    </select>

                    <select name="status" class="field-input sm:w-36">
                        <option value="">Semua status</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>

                    <button type="submit" class="btn-ghost !px-3">Filter</button>
                </form>
            </div>

            <div @if ($canManage)
                     data-datatable-bulk
                     data-action="{{ route('admin.payments.bulk') }}"
                     data-confirm="Hapus permanen pembayaran yang dipilih? Nominal tagihan akan disesuaikan kembali."
                 @endif>

                @if ($canManage)
                    <x-datatable-bulkbar :total="$payments->total()" label="Hapus Pembayaran" />
                @endif

                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                @if ($canManage)
                                    <th class="w-10">
                                        <input type="checkbox" data-check-all
                                               class="size-4 rounded border-line text-accent focus:ring-accent"
                                               aria-label="Pilih semua">
                                    </th>
                                @endif
                                <x-th-sort column="payment_number" label="Pembayaran" />
                                <th>Pelanggan</th>
                                <x-th-sort column="method" label="Metode" />
                                <x-th-sort column="amount" label="Nominal" align="right" />
                                <x-th-sort column="status" label="Status" />
                                <x-th-sort column="paid_at" label="Waktu" />
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>

                            @forelse ($payments as $payment)
                                @php
                                    $statusClass = match ($payment->status) {
                                        'paid' => 'badge-success',
                                        'pending' => 'badge-warning',
                                        'expired' => 'badge-neutral',
                                        default => 'badge-danger',
                                    };
                                @endphp
                                <tr>
                                    @if ($canManage)
                                        <td>
                                            <input type="checkbox" name="ids[]" value="{{ $payment->getKey() }}"
                                                   data-row-check
                                                   class="size-4 rounded border-line text-accent focus:ring-accent"
                                                   aria-label="Pilih {{ $payment->payment_number }}">
                                        </td>
                                    @endif
                                    <td>
                                    <a href="{{ route('admin.payments.show', $payment) }}"
                                       class="font-mono text-xs font-semibold text-primary hover:underline">
                                        {{ $payment->payment_number }}
                                    </a>
                                    <p class="text-[11px] text-ink-muted">
                                        {{ $payment->invoice?->invoice_number ?? '—' }}
                                    </p>
                                </td>
                                <td>
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold text-ink">
                                            {{ $payment->customer?->name ?? 'Pelanggan dihapus' }}
                                        </p>
                                        <p class="truncate font-mono text-[11px] text-ink-muted">
                                            {{ $payment->customer?->internet_number ?? '—' }}
                                            @unless ($tenant)
                                                &middot; {{ $payment->tenant?->code }}
                                            @endunless
                                        </p>
                                    </div>
                                </td>
                                <td>
                                    <span class="{{ $payment->isGateway() ? 'badge-neutral' : 'badge-warning' }}">
                                        {{ $payment->channelLabel() }}
                                    </span>
                                    @if ($payment->collector)
                                        <p class="mt-1 text-[11px] text-ink-muted">oleh {{ $payment->collector->name }}</p>
                                    @endif
                                    @if ($payment->isClaimed())
                                        <p class="mt-1 text-[11px] text-success">
                                            Klaim {{ $payment->settlement?->claim_number }}
                                        </p>
                                    @elseif ($payment->isClaimable())
                                        <p class="mt-1 text-[11px] font-medium text-accent">Belum diklaim</p>
                                    @endif
                                </td>
                                <td class="text-right font-semibold">
                                    Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}
                                </td>
                                <td><span class="{{ $statusClass }}">{{ $payment->statusLabel() }}</span></td>
                                <td class="text-xs text-ink-muted">
                                    {{ ($payment->paid_at ?? $payment->created_at)?->translatedFormat('d M Y H:i') }}
                                </td>
                                <td class="text-right">
                                    <a href="{{ route('admin.payments.show', $payment) }}"
                                       class="btn-ghost !px-3 !py-1.5 text-xs">Detail</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $canManage ? 8 : 7 }}" class="py-10 text-center">
                                    <p class="font-semibold text-ink">Belum ada pembayaran</p>
                                    <p class="mt-1 text-xs text-ink-muted">
                                        Catat pembayaran dari halaman detail tagihan.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    </table>
                </div>
            </div>

            <x-datatable-footer :paginator="$payments" :per-page="$perPage" :per-page-options="$perPageOptions" />
        </div>
    </div>
@endsection

