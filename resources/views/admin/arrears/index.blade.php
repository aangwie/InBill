@extends('layouts.app')

@section('title', 'Tunggakan')
@section('heading', 'Laporan Tunggakan')
@section('subheading', $tenant?->name ?? 'Gabungan seluruh mitra')

@section('content')
    <div class="space-y-4">
        <div class="card-overdue p-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-[11px] font-semibold tracking-widest text-white/85 uppercase">
                        Total Tunggakan
                    </p>
                    <p class="mt-1 text-3xl font-bold text-white">
                        Rp {{ number_format($total, 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-sm text-white/85">
                        {{ $rows->count() }} pelanggan menunggak
                    </p>
                </div>
                <a href="{{ route('admin.invoices.index') }}"
                   class="btn !bg-white !text-primary hover:!bg-white/90">
                    Lihat Tagihan
                </a>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="card-header flex-col gap-3 sm:flex-row sm:items-center">
                <div>
                    <h3 class="card-title">Rincian per Pelanggan</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Tunggakan = sisa tagihan lama + tunggakan yang ikut pada tagihan berjalan.
                        Invoice yang sudah diserap ke tagihan baru tidak dihitung dua kali.
                    </p>
                </div>

                <form method="GET" action="{{ route('admin.arrears.index') }}" class="flex gap-2">
                    <input type="search" name="search" value="{{ $search }}" class="field-input sm:w-56"
                           placeholder="Cari nama / nomor internet / WhatsApp">
                    <button type="submit" class="btn-ghost !px-3">Cari</button>
                </form>
            </div>

            <div data-datatable-bulk
                 data-action="{{ route('admin.arrears.bulk') }}"
                 data-confirm="Hapus permanen tunggakan pelanggan yang dipilih? Tagihan terbuka mereka akan dihapus dari database.">

                @if ($canManage)
                    <x-datatable-bulkbar :total="$rows->total()" label="Hapus Tunggakan" />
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
                                <th>Nomor Internet</th>
                                <th>WhatsApp</th>
                                @unless ($tenant)
                                    <th>Mitra</th>
                                @endunless
                                <x-th-sort column="amount" label="Tunggakan" align="right" />
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $row)
                                <tr>
                                    @if ($canManage)
                                        <td>
                                            <input type="checkbox" name="ids[]" value="{{ $row['customer_id'] }}"
                                                   data-row-check
                                                   class="size-4 rounded border-line text-accent focus:ring-accent"
                                                   aria-label="Pilih {{ $row['name'] }}">
                                        </td>
                                    @endif
                                    <td>
                                        <div class="flex items-center gap-3">
                                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-bold text-primary">
                                                {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($row['name'], 0, 2)) }}
                                            </span>
                                            <p class="truncate font-semibold text-ink">{{ $row['name'] }}</p>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="font-mono text-xs text-ink">{{ $row['internet_number'] }}</span>
                                    </td>
                                    <td class="text-xs text-ink-muted">{{ $row['whatsapp'] ?? '—' }}</td>
                                    @unless ($tenant)
                                        <td class="text-xs text-ink-muted">{{ $row['tenant']->name ?? '—' }}</td>
                                    @endunless
                                    <td class="text-right font-bold text-primary">
                                        Rp {{ number_format((float) $row['amount'], 0, ',', '.') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $canManage ? ($tenant ? 5 : 6) : ($tenant ? 4 : 5) }}" class="py-10 text-center">
                                        <p class="font-semibold text-success">Tidak ada tunggakan</p>
                                        <p class="mt-1 text-xs text-ink-muted">
                                            Semua tagihan pada periode sebelumnya sudah lunas.
                                        </p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <x-datatable-footer :paginator="$rows" :per-page="$perPage" :per-page-options="$perPageOptions" />
        </div>
    </div>
@endsection
