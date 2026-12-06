@extends('layouts.app')

@section('title', 'Tagihan')
@section('heading', 'Tagihan Bulanan')
@section('subheading', 'Periode '.($months[$month] ?? $month).' '.$year)

@section('content')
    <div class="space-y-4">
        @if ($errors->any())
            <div class="flex items-start gap-3 rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (session('generation_messages'))
            <div class="card border-l-4 border-l-accent p-4">
                <p class="text-sm font-semibold text-ink">Catatan pembuatan tagihan</p>
                <ul class="mt-2 space-y-1 text-xs text-ink-muted">
                    @foreach (session('generation_messages') as $message)
                        <li>• {{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Ringkasan periode --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card border-l-4 border-l-line p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Total Tagihan</p>
                <p class="mt-3 text-2xl font-bold text-ink">
                    Rp {{ number_format($periodTotals['billed'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">{{ $periodTotals['invoices'] }} tagihan diterbitkan</p>
            </div>

            <div class="card border-l-4 border-l-success p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Terbayar</p>
                <p class="mt-3 text-2xl font-bold text-success">
                    Rp {{ number_format($periodTotals['paid'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">{{ $periodTotals['paid_count'] }} pelanggan lunas</p>
            </div>

            <div class="card-overdue p-5">
                <p class="text-[11px] font-semibold tracking-wide text-white/85 uppercase">Belum Bayar</p>
                <p class="mt-3 text-2xl font-bold text-white">
                    Rp {{ number_format($periodTotals['outstanding'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-white/85">{{ $periodTotals['open_count'] }} pelanggan menunggu</p>
            </div>

            <div class="card border-l-4 border-l-primary p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Tunggakan</p>
                <p class="mt-3 text-2xl font-bold text-primary">
                    Rp {{ number_format($arrearsTotal, 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">
                    Rp {{ number_format($periodTotals['arrears'], 0, ',', '.') }} ikut di periode ini
                </p>
            </div>
        </div>

        @if ($canManage)
            <div class="grid gap-4 lg:grid-cols-2">
                {{-- Buat tagihan manual --}}
                <div class="card p-5">
                    <h3 class="card-title">Buat Tagihan Periode</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Scheduler membuat tagihan otomatis setiap tanggal
                        <span class="font-semibold text-ink">{{ $billingDueDay }}</span>.
                        Gunakan form ini untuk membuat atau mengejar periode tertentu.
                    </p>

                    <form method="POST" action="{{ route('admin.invoices.generate') }}"
                          class="mt-4 flex flex-wrap items-end gap-2">
                        @csrf
                        <div>
                            <label for="period_month" class="field-label">Bulan</label>
                            <select id="period_month" name="period_month" class="field-input w-36">
                                @foreach ($months as $value => $label)
                                    <option value="{{ $value }}" @selected((int) old('period_month', $month) === $value)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="period_year" class="field-label">Tahun</label>
                            <input id="period_year" name="period_year" type="number" min="2000" max="2100"
                                   value="{{ old('period_year', $year) }}" class="field-input w-28">
                        </div>
                        <button type="submit" class="btn-accent">Buat Tagihan</button>
                    </form>
                </div>

                {{-- Tanggal jatuh tempo --}}
                <div class="card p-5">
                    <h3 class="card-title">Jadwal Jatuh Tempo</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Scheduler berjalan setiap hari dan hanya membuat tagihan pada tanggal ini.
                        Jatuh tempo periode {{ ($months[$month] ?? $month).' '.$year }}:
                        <span class="font-semibold text-ink">
                            {{ $nextDueDate?->translatedFormat('d F Y') }}
                        </span>
                    </p>

                    <form method="POST" action="{{ route('admin.billing.settings') }}"
                          class="mt-4 flex flex-wrap items-end gap-2">
                        @csrf
                        @method('PUT')
                        <div>
                            <label for="billing_due_day" class="field-label">Tanggal (1-28)</label>
                            <input id="billing_due_day" name="billing_due_day" type="number" min="1" max="28"
                                   value="{{ old('billing_due_day', $billingDueDay) }}" class="field-input w-28">
                        </div>
                        <button type="submit" class="btn-ghost">Simpan Jadwal</button>
                    </form>
                </div>
            </div>
        @endif

        {{-- Filter --}}
        <div class="card overflow-hidden">
            <div class="card-header flex-col gap-3 lg:flex-row lg:items-center">
                <div>
                    <h3 class="card-title">Daftar Tagihan</h3>
                    <p class="mt-1 text-xs text-ink-muted">{{ $invoices->total() }} tagihan ditemukan</p>
                </div>
                <a href="{{ route('admin.arrears.index') }}" class="btn-ghost !px-3 !py-1.5 text-xs">
                    Laporan Tunggakan
                </a>
            </div>

            <form method="GET" action="{{ route('admin.invoices.index') }}"
                  class="grid gap-2 border-b border-line bg-canvas/60 px-5 py-4 sm:grid-cols-2 lg:grid-cols-5">
                <input type="search" name="search" value="{{ $search }}" class="field-input lg:col-span-2"
                       placeholder="Cari nomor invoice / nama / nomor internet">

                <select name="month" class="field-input">
                    @foreach ($months as $value => $label)
                        <option value="{{ $value }}" @selected($month === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <input type="number" name="year" value="{{ $year }}" min="2000" max="2100" class="field-input"
                       placeholder="Tahun">

                <div class="flex gap-2">
                    <select name="status" class="field-input">
                        <option value="">Semua status</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn-ghost !px-3">Filter</button>
                </div>
            </form>


            <div @if ($canManage)
                     data-datatable-bulk
                     data-action="{{ route('admin.invoices.bulk') }}"
                     data-confirm="Hapus permanen tagihan yang dipilih? Pembayaran yang terkait juga ikut terhapus dari database."
                 @endif>

                @if ($canManage)
                    <x-datatable-bulkbar :total="$invoices->total()" label="Hapus Tagihan" />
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
                                <th>Pelanggan</th>
                                <x-th-sort column="invoice_number" label="Invoice" />
                                <x-th-sort column="base_amount" label="Tagihan" align="right" />
                                <x-th-sort column="arrears_amount" label="Tunggakan" align="right" />
                                <x-th-sort column="total_amount" label="Total" align="right" />
                                <x-th-sort column="due_date" label="Jatuh Tempo" />
                                <x-th-sort column="status" label="Status" />
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($invoices as $invoice)
                                @php
                                    $effective = $invoice->effectiveStatus();
                                    $statusClass = match ($effective) {
                                        'paid' => 'badge-success',
                                        'overdue' => 'badge-danger',
                                        default => 'badge-warning',
                                    };
                                @endphp
                                <tr>
                                    @if ($canManage)
                                        <td>
                                            <input type="checkbox" name="ids[]" value="{{ $invoice->getKey() }}"
                                                   data-row-check
                                                   class="size-4 rounded border-line text-accent focus:ring-accent"
                                                   aria-label="Pilih {{ $invoice->invoice_number }}">
                                        </td>
                                    @endif
                                    <td>
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold text-ink">
                                            {{ $invoice->customer?->name ?? 'Pelanggan dihapus' }}
                                        </p>
                                        <p class="truncate font-mono text-xs text-ink-muted">
                                            {{ $invoice->customer?->internet_number ?? '—' }}
                                            @unless ($canManage)
                                                &middot; {{ $invoice->tenant?->code }}
                                            @endunless
                                        </p>
                                    </div>
                                </td>
                                <td>
                                    <a href="{{ route('admin.invoices.show', $invoice) }}"
                                       class="font-mono text-xs font-semibold text-primary hover:underline">
                                        {{ $invoice->invoice_number }}
                                    </a>
                                </td>
                                <td class="text-right text-xs">
                                    Rp {{ number_format((float) $invoice->base_amount, 0, ',', '.') }}
                                </td>
                                <td class="text-right text-xs">
                                    @if ((float) $invoice->arrears_amount > 0)
                                        <span class="font-semibold text-primary">
                                            Rp {{ number_format((float) $invoice->arrears_amount, 0, ',', '.') }}
                                        </span>
                                    @else
                                        <span class="text-ink-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-right font-semibold">
                                    Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}
                                </td>
                                <td class="text-xs">
                                    <p class="text-ink">{{ $invoice->due_date?->translatedFormat('d M Y') }}</p>
                                    @if ($effective === 'overdue' && $invoice->daysLate() > 0)
                                        <p class="font-semibold text-primary">{{ $invoice->daysLate() }} hari lewat</p>
                                    @endif
                                </td>
                                <td><span class="{{ $statusClass }}">{{ $invoice->statusLabel() }}</span></td>

                                <td>
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ route('admin.invoices.show', $invoice) }}"
                                           class="btn-ghost !px-3 !py-1.5 text-xs">Detail</a>

                                        @if ($canManage && ! $invoice->isPaid())
                                            <form method="POST" action="{{ route('admin.invoices.pay', $invoice) }}"
                                                  onsubmit="return confirm('Tandai tagihan ini lunas?');">
                                                @csrf
                                                <button type="submit" class="btn-accent !px-3 !py-1.5 text-xs">
                                                    Lunas
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $canManage ? 9 : 8 }}" class="py-10 text-center">
                                    <p class="font-semibold text-ink">Belum ada tagihan pada periode ini</p>
                                    <p class="mt-1 text-xs text-ink-muted">
                                        @if ($canManage)
                                            Gunakan tombol <span class="font-semibold text-accent">Buat Tagihan</span>
                                            di atas untuk menerbitkan tagihan periode ini.
                                        @else
                                            Belum ada mitra yang menerbitkan tagihan pada periode ini.
                                        @endif
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    </table>
                </div>
            </div>

            <x-datatable-footer :paginator="$invoices" :per-page="$perPage" :per-page-options="$perPageOptions" />
        </div>
    </div>
@endsection

