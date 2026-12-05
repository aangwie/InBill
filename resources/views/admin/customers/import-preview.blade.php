@extends('layouts.app')

@section('title', 'Pratinjau Impor')
@section('heading', 'Pratinjau Impor Pelanggan')
@section('subheading', 'Langkah 2 dari 2 — centang pelanggan yang masuk ke sistem billing')

@section('content')
    <div class="space-y-4">
        <div class="card p-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-[11px] font-semibold tracking-widest text-accent uppercase">Router Sumber</p>
                    <p class="mt-1 text-lg font-bold text-ink">{{ $router->name }}</p>
                    <p class="text-xs text-ink-muted">{{ $router->endpointLabel() }} &middot; {{ $options->label() }}</p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <span class="badge-neutral">{{ count($rows) }} baris dibaca</span>
                    <span class="badge-success">{{ $selectableCount }} siap diimpor</span>
                    @if ($duplicateCount > 0)
                        <span class="badge-danger">{{ $duplicateCount }} duplikat</span>
                    @endif
                </div>
            </div>

            <p class="mt-4 rounded-lg bg-canvas px-3 py-2 text-[11px] leading-relaxed text-ink-muted">
                Baris bertanda <span class="font-semibold text-primary">duplikat</span> tidak dapat dicentang karena
                nomor internetnya sudah ada di sistem billing (atau muncul lebih dari sekali pada data router).
                Hanya baris yang Anda centang yang akan disimpan.
            </p>
        </div>

        @if (count($rows) === 0)
            <div class="card p-10 text-center">
                <p class="font-semibold text-ink">Tidak ada data pada sumber yang dipilih</p>
                <p class="mx-auto mt-1 max-w-md text-xs text-ink-muted">
                    Router tidak mengembalikan entri PPP/Hotspot/DHCP. Pastikan sumber data dicentang dan
                    perangkat benar-benar memiliki konfigurasi pada menu tersebut.
                </p>
                <a href="{{ route('admin.customers.import') }}" class="btn-accent mt-4">Ulangi Pilihan</a>
            </div>
        @else
            <form method="POST" action="{{ route('admin.customers.import.confirm') }}" id="import-form">
                @csrf
                <input type="hidden" name="router_id" value="{{ $router->getKey() }}">
                <input type="hidden" name="dhcp_static_only" value="{{ $options->dhcpStaticOnly ? 1 : 0 }}">
                @foreach ($options->sources() as $source)
                    <input type="hidden" name="sources[]" value="{{ $source }}">
                @endforeach

                <div class="card overflow-hidden">
                    <div class="card-header flex-col gap-3 sm:flex-row sm:items-center">
                        <label class="flex cursor-pointer items-center gap-2 text-sm font-medium text-ink">
                            <input type="checkbox" id="select-all" checked
                                   class="size-4 rounded border-line text-accent focus:ring-accent">
                            Pilih semua yang bisa diimpor
                        </label>
                        <p class="text-xs text-ink-muted">
                            Terpilih: <span id="selected-count" class="font-semibold text-ink">{{ $selectableCount }}</span>
                            dari {{ $selectableCount }} pelanggan
                        </p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="table-base">
                            <thead>
                                <tr>
                                    <th class="w-10"></th>
                                    <th>Nomor Internet</th>
                                    <th>Nama</th>
                                    <th>WhatsApp</th>
                                    <th>Paket</th>
                                    <th>Tipe</th>
                                    <th>IP / MAC</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr class="{{ $row['is_duplicate'] ? 'bg-primary-soft/40' : '' }}">
                                        <td>
                                            @if ($row['is_selectable'])
                                                <input type="checkbox" name="selected[]" value="{{ $row['key'] }}"
                                                       checked data-importable
                                                       class="import-checkbox size-4 rounded border-line text-accent focus:ring-accent">
                                            @else
                                                <input type="checkbox" disabled
                                                       title="{{ $row['duplicate_reason'] }}"
                                                       class="size-4 rounded border-line">
                                            @endif
                                        </td>
                                        <td>
                                            <span class="font-mono text-xs font-semibold text-ink">{{ $row['internet_number'] }}</span>
                                            @if ($row['is_duplicate'])
                                                <span class="mt-1 block text-[11px] font-medium text-primary">
                                                    {{ $row['duplicate_reason'] }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="max-w-40 truncate">{{ $row['name'] }}</td>
                                        <td class="text-xs text-ink-muted">{{ $row['whatsapp'] ?? '—' }}</td>
                                        <td class="text-xs text-ink-muted">
                                            <span class="block">{{ $row['package_name'] ?? '—' }}</span>
                                            @if ($row['package_match_id'])
                                                <span class="mt-1 block text-[11px] font-medium text-success">
                                                    {{ $row['package_match_name'] }}
                                                    &middot; Rp {{ number_format((float) $row['package_match_fee'], 0, ',', '.') }}
                                                </span>
                                            @else
                                                <span class="mt-1 block text-[11px] text-ink-muted">harga belum ada</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="{{ $row['service_type'] === 'ppp' ? 'badge-warning' : 'badge-neutral' }}">
                                                {{ $row['service_label'] }}
                                            </span>
                                        </td>
                                        <td class="text-xs text-ink-muted">
                                            <span class="font-mono">{{ $row['ip_address'] ?? '—' }}</span>
                                            @if ($row['mac_address'])
                                                <span class="block font-mono text-[11px]">{{ $row['mac_address'] }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="{{ $row['status'] === 'active' ? 'badge-success' : 'badge-neutral' }}">
                                                {{ $row['status_label'] }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <button type="submit" class="btn-accent" id="import-submit">
                        Impor <span id="submit-count">{{ $selectableCount }}</span> Pelanggan Terpilih
                    </button>
                    <a href="{{ route('admin.customers.import') }}" class="btn-ghost">Ulangi Pilihan</a>
                    <a href="{{ route('admin.customers.index') }}" class="btn-ghost">Batal</a>
                    <p class="ml-auto text-[11px] text-ink-muted">
                        Duplikat otomatis dilewati walau tetap terkirim.
                    </p>
                </div>

                {{-- Paket default: bila dipilih, seluruh baris memakai paket ini --}}
                <div class="card mt-4 p-5">
                    <h3 class="card-title">Terapkan Paket Setelah Impor</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        {{ $matchedCount }} dari {{ count($rows) }} baris sudah cocok dengan paket
                        berdasarkan profil MikroTik. Pilih paket default di bawah bila ingin
                        memakai satu harga untuk semua baris yang diimpor.
                    </p>

                    <div class="mt-4 flex flex-wrap items-end gap-2">
                        <div class="min-w-64 flex-1">
                            <label for="package_id" class="field-label">Paket Default (opsional)</label>
                            <select id="package_id" name="package_id" class="field-input">
                                <option value="">— Cocokkan otomatis dari profil MikroTik —</option>
                                @foreach ($packages as $package)
                                    <option value="{{ $package->getKey() }}">{{ $package->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if ($packages->isEmpty())
                            <a href="{{ route('admin.packages.create') }}" class="btn-ghost !px-3 !py-1.5 text-xs">
                                + Buat Paket
                            </a>
                        @endif
                    </div>

                    <p class="mt-3 rounded-lg bg-canvas px-3 py-2 text-[11px] leading-relaxed text-ink-muted">
                        Baris yang belum mendapat harga tetap tersimpan; centang pelanggannya di menu
                        <span class="font-semibold text-ink">Pelanggan</span> lalu gunakan aksi
                        <span class="font-semibold text-ink">Terapkan Paket</span>.
                    </p>
                </div>
            </form>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const boxes = Array.from(document.querySelectorAll('.import-checkbox'));
            const selectAll = document.getElementById('select-all');
            const selectedCount = document.getElementById('selected-count');
            const submitCount = document.getElementById('submit-count');
            const submit = document.getElementById('import-submit');

            if (!boxes.length || !selectAll) {
                return;
            }

            const refresh = () => {
                const total = boxes.filter((box) => box.checked).length;

                if (selectedCount) {
                    selectedCount.textContent = String(total);
                }

                if (submitCount) {
                    submitCount.textContent = String(total);
                }

                if (submit) {
                    submit.disabled = total === 0;
                }

                selectAll.checked = total === boxes.length;
                selectAll.indeterminate = total > 0 && total < boxes.length;
            };

            selectAll.addEventListener('change', () => {
                boxes.forEach((box) => {
                    box.checked = selectAll.checked;
                });

                refresh();
            });

            boxes.forEach((box) => box.addEventListener('change', refresh));

            refresh();
        })();
    </script>
@endpush

