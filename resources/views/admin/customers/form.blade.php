@extends('layouts.app')

@php($isEdit = $customer->exists)

@section('title', $isEdit ? 'Ubah Pelanggan' : 'Tambah Pelanggan')
@section('heading', $isEdit ? 'Ubah Pelanggan' : 'Tambah Pelanggan')
@section('subheading', 'Nomor internet harus unik di dalam mitra Anda')

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">{{ $isEdit ? $customer->name : 'Pelanggan Baru' }}</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        {{ $isEdit ? 'Nomor internet: '.$customer->internet_number : 'Lengkapi data pelanggan di bawah' }}
                    </p>
                </div>
                <a href="{{ route('admin.customers.index') }}" class="btn-ghost !px-3 !py-1.5 text-xs">Kembali</a>
            </div>

            <form method="POST"
                  action="{{ $isEdit ? route('admin.customers.update', $customer) : route('admin.customers.store') }}"
                  class="space-y-5 p-5">
                @csrf
                @if ($isEdit)
                    @method('PUT')
                @endif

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
                    <div>
                        <label for="internet_number" class="field-label">Nomor Internet</label>
                        <input id="internet_number" name="internet_number" type="text" class="field-input font-mono"
                               value="{{ old('internet_number', $customer->internet_number) }}"
                               placeholder="contoh: budi01" required>
                        <p class="mt-1 text-[11px] text-ink-muted">Username PPPoE / Hotspot, atau hostname DHCP.</p>
                    </div>

                    <div>
                        <label for="name" class="field-label">Nama Pelanggan</label>
                        <input id="name" name="name" type="text" class="field-input"
                               value="{{ old('name', $customer->name) }}" placeholder="Budi Santoso" required>
                    </div>

                    <div>
                        <label for="whatsapp" class="field-label">Nomor WhatsApp</label>
                        <input id="whatsapp" name="whatsapp" type="text" class="field-input"
                               value="{{ old('whatsapp', $customer->whatsapp) }}" placeholder="081234567890">
                        <p class="mt-1 text-[11px] text-ink-muted">Otomatis dirapikan ke format 08xxxxxxxxxx.</p>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="package_id" class="field-label">Paket Internet</label>
                        <select id="package_id" name="package_id" class="field-input"
                                data-package-select>
                            <option value="">— Tanpa paket (isi manual) —</option>
                            @foreach ($packages as $option)
                                <option value="{{ $option->getKey() }}"
                                        data-name="{{ $option->name }}"
                                        data-fee="{{ (int) $option->monthly_fee }}"
                                        @selected((int) old('package_id', $customer->package_id) === $option->getKey())>
                                    {{ $option->label() }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[11px] text-ink-muted">
                            Memilih paket akan mengisi nama paket &amp; biaya bulanan secara otomatis.
                        </p>
                    </div>

                    <div>
                        <label for="package_name" class="field-label">Nama Paket</label>
                        <input id="package_name" name="package_name" type="text" class="field-input"
                               value="{{ old('package_name', $customer->package_name) }}" placeholder="10 Mbps">
                    </div>

                    <div>
                        <label for="monthly_fee" class="field-label">Biaya Bulanan (Rp)</label>
                        <input id="monthly_fee" name="monthly_fee" type="number" min="0" step="1000" class="field-input"
                               value="{{ old('monthly_fee', (int) $customer->monthly_fee) }}" placeholder="150000">
                    </div>

                    <div>
                        <label for="status" class="field-label">Status</label>
                        <select id="status" name="status" class="field-input" required>
                            @foreach ($statuses as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $customer->status) === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="mikrotik_service_type" class="field-label">Tipe Layanan MikroTik</label>
                        <select id="mikrotik_service_type" name="mikrotik_service_type" class="field-input" required>
                            @foreach ($serviceTypes as $value => $label)
                                <option value="{{ $value }}" @selected(old('mikrotik_service_type', $customer->mikrotik_service_type) === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="router_id" class="field-label">Router</label>
                        <select id="router_id" name="router_id" class="field-input">
                            <option value="">— Tanpa router —</option>
                            @foreach ($routers as $router)
                                <option value="{{ $router->getKey() }}"
                                        @selected((int) old('router_id', $customer->router_id) === $router->getKey())>
                                    {{ $router->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid gap-4 border-t border-line pt-5 sm:grid-cols-2">
                    <div>
                        <label for="ip_address" class="field-label">Alamat IP</label>
                        <input id="ip_address" name="ip_address" type="text" class="field-input font-mono"
                               value="{{ old('ip_address', $customer->ip_address) }}" placeholder="10.10.0.5">
                    </div>

                    <div>
                        <label for="mac_address" class="field-label">Alamat MAC</label>
                        <input id="mac_address" name="mac_address" type="text" class="field-input font-mono"
                               value="{{ old('mac_address', $customer->mac_address) }}" placeholder="AA:BB:CC:DD:EE:FF">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="address" class="field-label">Alamat Pemasangan</label>
                        <textarea id="address" name="address" rows="2" class="field-input"
                                  placeholder="Jl. Merdeka No. 10">{{ old('address', $customer->address) }}</textarea>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="notes" class="field-label">Catatan Internal</label>
                        <textarea id="notes" name="notes" rows="2" class="field-input"
                                  placeholder="Catatan untuk petugas lapangan">{{ old('notes', $customer->notes) }}</textarea>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                    <button type="submit" class="btn-accent">
                        {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Pelanggan' }}
                    </button>
                    <a href="{{ route('admin.customers.index') }}" class="btn-ghost">Batal</a>

                    @if ($isEdit && $customer->imported_at)
                        <span class="ml-auto text-xs text-ink-muted">
                            Diimpor {{ $customer->imported_at->translatedFormat('d M Y H:i') }}
                        </span>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const select = document.querySelector('[data-package-select]');
            const nameInput = document.getElementById('package_name');
            const feeInput = document.getElementById('monthly_fee');

            if (!select || !nameInput || !feeInput) {
                return;
            }

            // Mengisi nama paket & biaya bulanan dari paket yang dipilih.
            select.addEventListener('change', () => {
                const option = select.selectedOptions[0];

                if (!option || option.value === '') {
                    return;
                }

                if (option.dataset.name) {
                    nameInput.value = option.dataset.name;
                }

                if (option.dataset.fee) {
                    feeInput.value = option.dataset.fee;
                }
            });
        })();
    </script>
@endpush

