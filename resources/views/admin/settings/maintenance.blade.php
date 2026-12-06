@extends('layouts.app')

@section('title', 'Pemeliharaan Platform')
@section('heading', 'Pemeliharaan Platform')
@section('subheading', 'Pull GitHub, migrasi, cache & symlink — hanya Super Admin')

@section('content')
    <div class="mx-auto max-w-5xl space-y-4">
        @if ($errors->any())
            <div class="rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (session('maintenance_error'))
            <div class="flex items-start gap-3 rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary"
                 role="alert">
                <svg class="mt-0.5 size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M12 9v3.75m0 3.75h.008M10.34 3.94 2.7 17.06A1.5 1.5 0 0 0 4 19.5h16a1.5 1.5 0 0 0 1.3-2.44L13.66 3.94a1.5 1.5 0 0 0-2.6 0Z"/>
                </svg>
                <span>{{ session('maintenance_error') }}</span>
            </div>
        @endif

        {{-- Ringkasan lingkungan server --}}
        <div class="card border-l-4 border-l-primary p-5">
            <p class="text-[11px] font-semibold tracking-widest text-primary uppercase">Lingkungan Server</p>

            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl bg-canvas px-3 py-2">
                    <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">PHP / Laravel</p>
                    <p class="mt-1 text-sm font-bold text-ink">
                        {{ $environment['php'] }} &middot; {{ $environment['laravel'] }}
                    </p>
                </div>
                <div class="rounded-xl bg-canvas px-3 py-2">
                    <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Environment</p>
                    <p class="mt-1 text-sm font-bold text-ink">{{ $environment['environment'] }}</p>
                </div>
                <div class="rounded-xl bg-canvas px-3 py-2">
                    <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Git</p>
                    <p class="mt-1 text-sm font-bold {{ $environment['git'] ? 'text-success' : 'text-primary' }}">
                        {{ $environment['git'] ? 'Tersedia' : 'Tidak tersedia' }}
                    </p>
                </div>
                <div class="rounded-xl bg-canvas px-3 py-2">
                    <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Symlink Storage</p>
                    <p class="mt-1 text-sm font-bold {{ $storageLink['exists'] ? 'text-success' : 'text-primary' }}">
                        {{ $storageLink['exists'] ? 'Ada' : 'Belum dibuat' }}
                    </p>
                </div>
            </div>

            <p class="mt-3 truncate rounded-xl bg-canvas px-3 py-2 font-mono text-[11px] text-ink-muted">
                {{ $environment['base_path'] }}
            </p>
        </div>

        {{-- Kredensial GitHub --}}
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Token GitHub</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Personal Access Token berformat
                        <span class="font-mono">github_pat_xxxxxxxxxxxxxxxxxxxxxx</span>
                        untuk menarik kode terbaru dari GitHub ke hosting.
                    </p>
                </div>
                <span class="{{ $setting->isConfigured() ? 'badge-success' : 'badge-neutral' }}">
                    {{ $setting->statusLabel() }}
                </span>
            </div>

            <form method="POST" action="{{ route('admin.settings.maintenance.github') }}" class="space-y-4 p-5">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="token" class="field-label">Personal Access Token</label>
                        <input id="token" name="token" type="password" class="field-input font-mono"
                               autocomplete="new-password"
                               placeholder="{{ $setting->maskedToken() ?? 'github_pat_xxxxxxxxxxxxxxxxxxxxxx' }}">
                        <p class="mt-1 text-[11px] leading-relaxed text-ink-muted">
                            Disimpan terenkripsi dan tidak pernah ditampilkan kembali. Kosongkan bila tidak diubah.
                            Token butuh izin <span class="font-semibold text-ink">Contents: Read</span>
                            pada repositori.
                        </p>
                    </div>

                    <div>
                        <label for="repository" class="field-label">Repositori</label>
                        <input id="repository" name="repository" type="text" class="field-input font-mono"
                               value="{{ old('repository', $setting->repository) }}"
                               placeholder="aangwie/InBill" required>
                        <p class="mt-1 text-[11px] text-ink-muted">Format <span class="font-mono">owner/repo</span>.</p>
                    </div>

                    <div>
                        <label for="branch" class="field-label">Branch</label>
                        <input id="branch" name="branch" type="text" class="field-input font-mono"
                               value="{{ old('branch', $setting->branch ?: 'main') }}"
                               placeholder="main" required>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                    <button type="submit" class="btn-accent">Simpan Kredensial</button>

                    @if ($setting->updated_at)
                        <span class="text-xs text-ink-muted">
                            Diperbarui {{ $setting->updated_at->translatedFormat('d M Y H:i') }}
                        </span>
                    @endif

                    @if ($setting->last_pulled_at)
                        <span class="text-xs text-ink-muted">
                            &middot; Pull terakhir {{ $setting->last_pulled_at->translatedFormat('d M Y H:i') }}
                            ({{ $setting->last_pull_status === 'success' ? 'berhasil' : 'gagal' }})
                        </span>
                    @endif
                </div>
            </form>

            @if ($setting->isConfigured())
                <form method="POST" action="{{ route('admin.settings.maintenance.github.forget') }}"
                      class="border-t border-line px-5 py-3"
                      onsubmit="return confirm('Hapus token GitHub tersimpan?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-xs font-semibold text-primary hover:underline">
                        Hapus token tersimpan
                    </button>
                </form>
            @endif
        </div>


        {{-- Tombol aksi pemeliharaan --}}
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Jalankan Perintah</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Dijalankan langsung di server ini; seluruh keluarannya tampil pada terminal di bawah.
                    </p>
                </div>
            </div>

            <div class="grid gap-4 p-5 sm:grid-cols-2">
                {{-- 1. Pull GitHub --}}
                <div class="flex flex-col rounded-xl border border-line p-4">
                    <p class="text-sm font-semibold text-ink">Pull dari GitHub</p>
                    <p class="mt-1 font-mono text-[11px] text-ink-muted">
                        git fetch + git merge --ff-only ({{ $setting->branchName() }})
                    </p>
                    <p class="mt-2 flex-1 text-xs leading-relaxed text-ink-muted">
                        Menarik kode terbaru. Bila ada perubahan lokal yang bertabrakan, proses
                        dihentikan tanpa <span class="font-mono">reset --hard</span>.
                    </p>
                    <form method="POST" action="{{ route('admin.settings.maintenance.pull') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn-primary w-full" @disabled(! $setting->isConfigured())>
                            Pull Sekarang
                        </button>
                    </form>
                </div>

                {{-- 2. Migrasi --}}
                <div class="flex flex-col rounded-xl border border-line p-4">
                    <p class="text-sm font-semibold text-ink">Migrasi Database</p>
                    <p class="mt-1 font-mono text-[11px] text-ink-muted">php artisan migrate --force</p>
                    <p class="mt-2 flex-1 text-xs leading-relaxed text-ink-muted">
                        Menjalankan migrasi yang belum dieksekusi pada database hosting.
                    </p>
                    <form method="POST" action="{{ route('admin.settings.maintenance.migrate') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn-accent w-full">Jalankan Migrasi</button>
                    </form>
                </div>

                {{-- 3. Clear cache & config --}}
                <div class="flex flex-col rounded-xl border border-line p-4">
                    <p class="text-sm font-semibold text-ink">Bersihkan Cache &amp; Config</p>
                    <p class="mt-1 font-mono text-[11px] text-ink-muted">
                        php artisan optimize:clear &middot; config:clear &middot; cache:clear
                    </p>
                    <p class="mt-2 flex-1 text-xs leading-relaxed text-ink-muted">
                        Wajib setelah mengubah <span class="font-mono">.env</span> atau menarik kode baru
                        agar konfigurasi &amp; view terbaru dipakai.
                    </p>
                    <form method="POST" action="{{ route('admin.settings.maintenance.cache') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn-accent w-full">Bersihkan Cache</button>
                    </form>
                </div>

                {{-- 4. Symlink storage --}}
                <div class="flex flex-col rounded-xl border border-line p-4">
                    <p class="text-sm font-semibold text-ink">Buat Symlink Storage</p>
                    <p class="mt-1 font-mono text-[11px] text-ink-muted">php artisan storage:link</p>
                    <p class="mt-2 flex-1 text-xs leading-relaxed text-ink-muted">
                        Menghubungkan <span class="font-mono">public/storage</span> ke
                        <span class="font-mono">storage/app/public</span> agar bukti transfer
                        &amp; logo dapat diakses publik.
                    </p>
                    <form method="POST" action="{{ route('admin.settings.maintenance.symlink') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn-ghost w-full">Buat Symlink</button>
                    </form>
                </div>
            </div>
        </div>


        {{-- Aksi pemeliharaan --}}
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Jalankan Perintah</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Setiap perintah dijalankan di server ini; keluarannya tampil pada terminal di bawah.
                    </p>
                </div>
            </div>

            <div class="grid gap-4 p-5 sm:grid-cols-2">
                {{-- Pull --}}
                <div class="rounded-xl border border-line p-4">
                    <p class="text-sm font-semibold text-ink">Pull dari GitHub</p>
                    <p class="mt-1 font-mono text-[11px] text-ink-muted">
                        git fetch + git merge --ff-only ({{ $setting->branchName() }})
                    </p>
                    <p class="mt-2 text-xs leading-relaxed text-ink-muted">
                        Tidak memakai reset paksa, sehingga perubahan lokal di hosting tidak hilang
                        tanpa peringatan.
                    </p>
                    <form method="POST" action="{{ route('admin.settings.maintenance.pull') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn-primary w-full" @disabled(! $setting->isConfigured())>
                            Pull Sekarang
                        </button>
                    </form>
                </div>

                {{-- Migrasi --}}
                <div class="rounded-xl border border-line p-4">
                    <p class="text-sm font-semibold text-ink">Migrasi Database</p>
                    <p class="mt-1 font-mono text-[11px] text-ink-muted">php artisan migrate --force</p>
                    <p class="mt-2 text-xs leading-relaxed text-ink-muted">
                        Menjalankan migrasi yang belum dieksekusi pada database hosting.
                    </p>
                    <form method="POST" action="{{ route('admin.settings.maintenance.migrate') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn-accent w-full">Jalankan Migrasi</button>
                    </form>
                </div>

                {{-- Cache & config --}}
                <div class="rounded-xl border border-line p-4">
                    <p class="text-sm font-semibold text-ink">Bersihkan Cache &amp; Config</p>
                    <p class="mt-1 font-mono text-[11px] text-ink-muted">
                        optimize:clear &middot; config:clear &middot; cache:clear
                    </p>
                    <p class="mt-2 text-xs leading-relaxed text-ink-muted">
                        Wajib setelah mengubah <span class="font-mono">.env</span> atau menarik kode baru
                        agar konfigurasi terbaru dipakai.
                    </p>
                    <form method="POST" action="{{ route('admin.settings.maintenance.cache') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn-accent w-full">Bersihkan Cache</button>
                    </form>
                </div>

                {{-- Symlink --}}
                <div class="rounded-xl border border-line p-4">
                    <p class="text-sm font-semibold text-ink">Buat Symlink Storage</p>
                    <p class="mt-1 font-mono text-[11px] text-ink-muted">php artisan storage:link</p>
                    <p class="mt-2 text-xs leading-relaxed text-ink-muted">
                        Menghubungkan <span class="font-mono">public/storage</span> ke
                        <span class="font-mono">storage/app/public</span> agar bukti transfer dan logo
                        dapat diakses publik.
                    </p>
                    <form method="POST" action="{{ route('admin.settings.maintenance.symlink') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn-ghost w-full">Buat Symlink</button>
                    </form>
                </div>
            </div>
        </div>


        {{-- Terminal: seluruh keluaran perintah --}}
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Terminal</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        @if ($activeLog)
                            {{ $activeLog->actionLabel() }} &middot;
                            <span class="font-mono">{{ $activeLog->command }}</span>
                        @else
                            Belum ada perintah yang dijalankan.
                        @endif
                    </p>
                </div>
                @if ($activeLog)
                    <span class="{{ $activeLog->statusClass() }}">{{ $activeLog->statusLabel() }}</span>
                @endif
            </div>

            <div class="bg-slate-900 p-4">
                @if ($activeLog === null)
                    <p class="font-mono text-xs text-slate-400">
                        $ menunggu perintah&hellip; jalankan salah satu tombol di atas.
                    </p>
                @else
                    <div class="max-h-96 overflow-auto">
                        <pre class="font-mono text-[11.5px] leading-relaxed whitespace-pre-wrap">@foreach ($activeLog->terminalLines() as $line)<span class="{{ $line['class'] }}">{{ $line['text'] === '' ? ' ' : $line['text'] }}
</span>@endforeach</pre>
                    </div>

                    <p class="mt-3 border-t border-white/10 pt-2 font-mono text-[11px] text-slate-400">
                        {{ $activeLog->actionLabel() }} &middot; {{ $activeLog->durationLabel() }}
                        @if ($activeLog->user)
                            &middot; {{ $activeLog->user->name }}
                        @endif
                        &middot; {{ $activeLog->created_at->translatedFormat('d M Y H:i:s') }}
                    </p>
                @endif
            </div>
        </div>

        {{-- Riwayat eksekusi --}}
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Riwayat Perintah</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        {{ $logs->count() }} eksekusi terakhir. Klik baris untuk melihat keluarannya.
                    </p>
                </div>
            </div>

            @if ($logs->isEmpty())
                <p class="p-5 text-xs text-ink-muted">Belum ada riwayat.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Perintah</th>
                                <th>Status</th>
                                <th>Durasi</th>
                                <th>Oleh</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($logs as $log)
                                <tr class="{{ $activeLog && $activeLog->is($log) ? 'bg-canvas' : '' }}">
                                    <td class="whitespace-nowrap text-xs text-ink-muted">
                                        <a href="{{ route('admin.settings.maintenance.index', ['log' => $log->getKey()]) }}"
                                           class="font-semibold text-primary hover:underline">
                                            {{ $log->created_at->translatedFormat('d M Y H:i:s') }}
                                        </a>
                                    </td>
                                    <td class="text-xs">
                                        <span class="font-semibold text-ink">{{ $log->actionLabel() }}</span>
                                        <span class="mt-0.5 block font-mono text-[11px] text-ink-muted">
                                            {{ $log->command }}
                                        </span>
                                    </td>
                                    <td><span class="{{ $log->statusClass() }}">{{ $log->statusLabel() }}</span></td>
                                    <td class="whitespace-nowrap text-xs text-ink-muted">{{ $log->durationLabel() }}</td>
                                    <td class="text-xs text-ink-muted">{{ $log->user?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <p class="rounded-xl bg-canvas px-4 py-3 text-[11px] leading-relaxed text-ink-muted">
            Token GitHub disimpan terenkripsi dan disensor dari seluruh keluaran terminal.
            Perintah dijalankan melalui <span class="font-mono">Artisan::call()</span> dan
            <span class="font-mono">Symfony Process</span> tanpa shell, sehingga aman pada hosting
            yang mematikan <span class="font-mono">exec()</span>.
        </p>
    </div>
@endsection

