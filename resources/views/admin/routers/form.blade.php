@extends('layouts.app')

@php($isEdit = $router->exists)

@section('title', $isEdit ? 'Ubah Router' : 'Tambah Router')
@section('heading', $isEdit ? 'Ubah Router' : 'Tambah Router')
@section('subheading', 'Kredensial API disimpan terenkripsi dan tidak pernah ditampilkan kembali')

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">{{ $isEdit ? $router->name : 'Router Baru' }}</h3>
                    <p class="mt-1 text-xs text-ink-muted">IP statis atau DDNS yang dapat dijangkau server InBill</p>
                </div>
                <a href="{{ route('admin.routers.index') }}" class="btn-ghost !px-3 !py-1.5 text-xs">Kembali</a>
            </div>

            <form method="POST"
                  action="{{ $isEdit ? route('admin.routers.update', $router) : route('admin.routers.store') }}"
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
                    <div class="sm:col-span-2">
                        <label for="name" class="field-label">Nama Router</label>
                        <input id="name" name="name" type="text" class="field-input"
                               value="{{ old('name', $router->name) }}" placeholder="Contoh: Router Pusat Netindo" required>
                    </div>

                    <div>
                        <label for="host" class="field-label">IP / DDNS</label>
                        <input id="host" name="host" type="text" class="field-input font-mono"
                               value="{{ old('host', $router->host) }}" placeholder="10.10.10.1 atau router.mitra.net" required>
                        <p class="mt-1 text-[11px] text-ink-muted">Tanpa http:// dan tanpa garis miring.</p>
                    </div>

                    <div>
                        <label for="api_port" class="field-label">Port API</label>
                        <input id="api_port" name="api_port" type="number" min="1" max="65535" class="field-input"
                               value="{{ old('api_port', $router->api_port ?? \App\Models\Router::DEFAULT_API_PORT) }}" required>
                        <p class="mt-1 text-[11px] text-ink-muted">Default 8728 (API) / 8729 (API-SSL).</p>
                    </div>

                    <div>
                        <label for="username" class="field-label">Username API</label>
                        <input id="username" name="username" type="text" class="field-input"
                               value="{{ old('username', $router->username) }}" placeholder="inbill" required
                               autocomplete="off">
                    </div>

                    <div>
                        <label for="password" class="field-label">Password API</label>
                        <input id="password" name="password" type="password" class="field-input"
                               placeholder="{{ $isEdit ? 'Kosongkan bila tidak diubah' : '••••••••' }}"
                               @required(! $isEdit) autocomplete="new-password">
                        <p class="mt-1 text-[11px] text-ink-muted">
                            Disimpan dengan enkripsi Laravel (APP_KEY). Tidak dapat dilihat kembali.
                        </p>
                    </div>
                </div>

                <div class="space-y-3 rounded-xl bg-canvas p-4">
                    <label for="use_ssl" class="flex cursor-pointer items-start gap-3">
                        <input type="hidden" name="use_ssl" value="0">
                        <input id="use_ssl" name="use_ssl" type="checkbox" value="1"
                               @checked(old('use_ssl', $router->use_ssl))
                               class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                        <span>
                            <span class="block text-sm font-medium text-ink">Gunakan API-SSL</span>
                            <span class="block text-xs text-ink-muted">Aktifkan bila service <span class="font-mono">api-ssl</span> dipakai (biasanya port 8729).</span>
                        </span>
                    </label>

                    <label for="is_active" class="flex cursor-pointer items-start gap-3">
                        <input type="hidden" name="is_active" value="0">
                        <input id="is_active" name="is_active" type="checkbox" value="1"
                               @checked(old('is_active', $router->is_active ?? true))
                               class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                        <span>
                            <span class="block text-sm font-medium text-ink">Router aktif</span>
                            <span class="block text-xs text-ink-muted">Router nonaktif tidak dapat dipakai untuk impor.</span>
                        </span>
                    </label>
                </div>

                <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                    <button type="submit" class="btn-accent">
                        {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Router' }}
                    </button>
                    <a href="{{ route('admin.routers.index') }}" class="btn-ghost">Batal</a>

                    @if ($isEdit)
                        <span class="ml-auto text-xs text-ink-muted">
                            Terakhir sinkron:
                            {{ $router->last_synced_at?->translatedFormat('d M Y H:i') ?? 'belum pernah' }}
                        </span>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endsection

