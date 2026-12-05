@extends('layouts.app')

@php($isEdit = $package->exists)

@section('title', $isEdit ? 'Ubah Paket' : 'Tambah Paket')
@section('heading', $isEdit ? 'Ubah Paket Internet' : 'Tambah Paket Internet')
@section('subheading', 'Harga paket menjadi acuan tagihan bulanan pelanggan')

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">{{ $isEdit ? $package->name : 'Paket Baru' }}</h3>
                    <p class="mt-1 text-xs text-ink-muted">Nama paket harus unik di dalam mitra Anda</p>
                </div>
                <a href="{{ route('admin.packages.index') }}" class="btn-ghost !px-3 !py-1.5 text-xs">Kembali</a>
            </div>

            <form method="POST"
                  action="{{ $isEdit ? route('admin.packages.update', $package) : route('admin.packages.store') }}"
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
                        <label for="name" class="field-label">Nama Paket</label>
                        <input id="name" name="name" type="text" class="field-input"
                               value="{{ old('name', $package->name) }}" placeholder="Contoh: Paket 10 Mbps" required>
                    </div>

                    <div>
                        <label for="monthly_fee" class="field-label">Harga per Bulan (Rp)</label>
                        <input id="monthly_fee" name="monthly_fee" type="number" min="0" step="1000" class="field-input"
                               value="{{ old('monthly_fee', (int) $package->monthly_fee) }}" placeholder="150000" required>
                    </div>

                    <div>
                        <label for="code" class="field-label">Kode Paket</label>
                        <input id="code" name="code" type="text" class="field-input font-mono"
                               value="{{ old('code', $package->code) }}" placeholder="P10">
                        <p class="mt-1 text-[11px] text-ink-muted">Opsional, untuk identifikasi internal.</p>
                    </div>

                    <div>
                        <label for="speed" class="field-label">Kecepatan</label>
                        <input id="speed" name="speed" type="text" class="field-input"
                               value="{{ old('speed', $package->speed) }}" placeholder="10 Mbps">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="mikrotik_profile" class="field-label">Profil MikroTik</label>
                        <input id="mikrotik_profile" name="mikrotik_profile" type="text" class="field-input font-mono"
                               value="{{ old('mikrotik_profile', $package->mikrotik_profile) }}" placeholder="10M">
                        <p class="mt-1 text-[11px] text-ink-muted">
                            Nama profile pada RouterOS (<span class="font-mono">/ppp/secret</span> atau
                            <span class="font-mono">/ip/hotspot/user</span>). Dipakai untuk mencocokkan paket
                            otomatis saat impor pelanggan.
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="description" class="field-label">Deskripsi</label>
                        <textarea id="description" name="description" rows="2" class="field-input"
                                  placeholder="Catatan paket (opsional)">{{ old('description', $package->description) }}</textarea>
                    </div>
                </div>

                <div class="rounded-xl bg-canvas p-4">
                    <label for="is_active" class="flex cursor-pointer items-start gap-3">
                        <input type="hidden" name="is_active" value="0">
                        <input id="is_active" name="is_active" type="checkbox" value="1"
                               @checked(old('is_active', $package->is_active ?? true))
                               class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                        <span>
                            <span class="block text-sm font-medium text-ink">Paket aktif</span>
                            <span class="block text-xs text-ink-muted">
                                Paket nonaktif tidak muncul pada pilihan penerapan paket.
                            </span>
                        </span>
                    </label>
                </div>

                <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                    <button type="submit" class="btn-accent">
                        {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Paket' }}
                    </button>
                    <a href="{{ route('admin.packages.index') }}" class="btn-ghost">Batal</a>

                    @if ($isEdit)
                        <span class="ml-auto text-xs text-ink-muted">
                            {{ $package->customers()->count() }} pelanggan memakai paket ini
                        </span>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endsection
