@extends('layouts.app')

@section('title', 'Dashboard')
@section('heading', 'Dashboard')
@section('subheading', $isSuperAdmin ? 'Ringkasan platform lintas mitra' : $tenant->name.' · '.$tenant->code)

@section('content')
    <div class="space-y-6">
        {{-- Status modul --}}
        <div class="flex items-start gap-3 rounded-xl border border-success/25 bg-success-soft px-4 py-3 text-sm text-ink">
            <svg class="mt-0.5 size-5 shrink-0 text-success" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
            </svg>
            <p>
                <span class="font-semibold">Engine tagihan aktif.</span>
                Tagihan dibuat otomatis oleh scheduler setiap tanggal
                <span class="font-semibold">{{ $tenant?->billingDueDay() ?? \App\Models\Tenant::DEFAULT_BILLING_DUE_DAY }}</span>
                dan tunggakan bulan sebelumnya ikut diakumulasikan ke tagihan berikutnya.
                Angka di bawah diambil langsung dari tabel <span class="font-mono">invoices</span>.
            </p>
        </div>

        @if ($isSuperAdmin)
            {{-- ============ DASHBOARD SUPER ADMIN ============ --}}
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-[11px] font-semibold tracking-widest text-accent uppercase">Platform</p>
                    <h2 class="mt-1 text-2xl font-bold tracking-tight text-ink">
                        Halo, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}
                    </h2>
                    <p class="mt-1 text-sm text-ink-muted">
                        Anda melihat seluruh mitra. Data setiap mitra tetap terisolasi satu sama lain.
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('admin.tenants.index') }}" class="btn-accent">Kelola Mitra</a>
                    <a href="{{ route('admin.users.index') }}" class="btn-ghost">Semua Pengguna</a>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="card border-l-4 border-l-primary p-5">
                    <p class="text-xs font-semibold tracking-wide text-ink-muted uppercase">Total Mitra</p>
                    <p class="mt-3 text-3xl font-bold tracking-tight text-ink">{{ $stats['primary'] }}</p>
                    <p class="mt-1 text-xs text-ink-muted">ISP &amp; RT/RW Net terdaftar</p>
                </div>

                <div class="card border-l-4 border-l-success p-5">
                    <p class="text-xs font-semibold tracking-wide text-ink-muted uppercase">Mitra Aktif</p>
                    <p class="mt-3 text-3xl font-bold tracking-tight text-success">{{ $stats['active'] }}</p>
                    <p class="mt-1 text-xs text-ink-muted">Langganan berjalan</p>
                </div>

                <div class="card border-l-4 border-l-accent p-5">
                    <p class="text-xs font-semibold tracking-wide text-ink-muted uppercase">Total Pengguna</p>
                    <p class="mt-3 text-3xl font-bold tracking-tight text-ink">{{ $stats['users'] }}</p>
                    <p class="mt-1 text-xs text-ink-muted">Super Admin, Admin, Petugas</p>
                </div>

                <div class="card border-l-4 border-l-line p-5">
                    <p class="text-xs font-semibold tracking-wide text-ink-muted uppercase">Pengguna Aktif</p>
                    <p class="mt-3 text-3xl font-bold tracking-tight text-ink">{{ $stats['users_active'] }}</p>
                    <p class="mt-1 text-xs text-ink-muted">Dapat login hari ini</p>
                </div>
            </div>

            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Mitra Terbaru</h3>
                        <p class="mt-1 text-xs text-ink-muted">Lima mitra yang paling baru bergabung</p>
                    </div>
                    <a href="{{ route('admin.tenants.index') }}" class="text-xs font-semibold text-primary hover:underline">
                        Lihat semua
                    </a>
                </div>

                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Mitra</th>
                                <th>Tipe</th>
                                <th class="text-right">Pengguna</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($tenants as $item)
                                @php
                                    $statusClass = match ($item->status()) {
                                        'active' => 'badge-success',
                                        'trial' => 'badge-warning',
                                        'expired' => 'badge-danger',
                                        default => 'badge-neutral',
                                    };
                                @endphp
                                <tr>
                                    <td>
                                        <div class="flex items-center gap-3">
                                            <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-xs font-bold text-primary">
                                                {{ $item->initial() }}
                                            </span>
                                            <div>
                                                <p class="font-semibold text-ink">{{ $item->name }}</p>
                                                <p class="text-xs text-ink-muted">{{ $item->code }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-ink-muted">{{ $item->typeLabel() }}</td>
                                    <td class="text-right font-semibold">{{ $item->users_count }}</td>
                                    <td><span class="{{ $statusClass }}">{{ $item->statusLabel() }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-8 text-center text-ink-muted">Belum ada mitra terdaftar.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            {{-- ============ DASHBOARD ADMIN MITRA / PETUGAS ============ --}}
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-[11px] font-semibold tracking-widest text-accent uppercase">Ringkasan Mitra</p>
                    <h2 class="mt-1 text-2xl font-bold tracking-tight text-ink">
                        Halo, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}
                    </h2>
                    <p class="mt-1 text-sm text-ink-muted">
                        {{ $tenant->name }} &middot; {{ $tenant->typeLabel() }} &middot; {{ $tenant->code }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('admin.customers.import') }}" class="btn-accent">Sinkronisasi MikroTik</a>
                    <a href="{{ route('admin.users.index') }}" class="btn-ghost">Kelola Pengguna</a>
                </div>
            </div>

            {{-- Kartu ringkasan tagihan --}}
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="card border-l-4 border-l-success p-5">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-xs font-semibold tracking-wide text-ink-muted uppercase">Total Pemasukan</p>
                        <span class="flex size-9 items-center justify-center rounded-xl bg-success-soft text-success">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M2.25 18 9 11.25l3.75 3.75L21 6.75M21 6.75h-5.25M21 6.75v5.25"/>
                            </svg>
                        </span>
                    </div>
                    <p class="mt-4 text-2xl font-bold tracking-tight text-ink">
                        Rp {{ number_format((int) $billing['revenue_this_month'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-ink-muted">
                        {{ $billing['period_label'] }} &middot; {{ $billing['paid_customers'] }}
                        dari {{ $billing['invoices_this_month'] }} tagihan lunas
                    </p>
                </div>

                <div class="card-overdue p-5">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-xs font-semibold tracking-wide text-white/85 uppercase">Belum Bayar</p>
                        <span class="flex size-9 items-center justify-center rounded-xl bg-white/20 text-white">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M12 6v6h4.5M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z"/>
                            </svg>
                        </span>
                    </div>
                    <p class="mt-4 text-2xl font-bold tracking-tight text-white">
                        Rp {{ number_format((int) $billing['due_this_month'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-white/85">
                        {{ $billing['unpaid_customers'] }} pelanggan menunggu pembayaran
                    </p>
                </div>

                <div class="card border-l-4 border-l-primary p-5">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-xs font-semibold tracking-wide text-ink-muted uppercase">Tunggakan</p>
                        <span class="badge-danger">{{ $billing['overdue_customers'] }} lewat</span>
                    </div>
                    <p class="mt-4 text-2xl font-bold tracking-tight text-primary">
                        Rp {{ number_format((int) $billing['arrears_total'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-ink-muted">
                        {{ $billing['isolated_customers'] }} pelanggan terisolir &middot;
                        <a href="{{ route('admin.arrears.index') }}" class="font-semibold text-primary hover:underline">
                            rincian
                        </a>
                    </p>
                </div>

                <div class="card border-l-4 border-l-accent p-5">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-xs font-semibold tracking-wide text-ink-muted uppercase">Pelanggan</p>
                        <span class="flex size-9 items-center justify-center rounded-xl bg-accent-soft text-accent">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M15 19.5a3.75 3.75 0 0 0-7.5 0M12 12.75a3.75 3.75 0 1 0 0-7.5 3.75 3.75 0 0 0 0 7.5Z"/>
                            </svg>
                        </span>
                    </div>
                    <p class="mt-4 text-2xl font-bold tracking-tight text-ink">
                        {{ number_format((int) $billing['customers_total'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-ink-muted">
                        {{ $billing['customers_active'] }} aktif &middot;
                        <a href="{{ route('admin.customers.index') }}" class="font-semibold text-accent hover:underline">
                            kelola
                        </a>
                    </p>
                </div>
            </div>

            {{-- Aksi cepat --}}
            <div class="card p-5">
                <div class="flex flex-col gap-1">
                    <h3 class="card-title">Aksi Cepat</h3>
                    <p class="text-xs text-ink-muted">
                        Tombol oranye untuk aksi manual, tombol merah untuk pembayaran otomatis.
                    </p>
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <a href="{{ route('admin.invoices.index') }}" class="btn-accent">
                        Buat / Lihat Tagihan
                    </a>
                    <a href="{{ route('admin.arrears.index') }}" class="btn-outline-primary">
                        Laporan Tunggakan
                    </a>
                    <a href="{{ route('admin.customers.import') }}" class="btn-ghost">
                        Sinkronisasi MikroTik
                    </a>
                    <button type="button" class="btn-primary" disabled title="Integrasi payment gateway belum aktif">
                        Bayar via Payment Gateway
                    </button>
                </div>
            </div>

            @php
                $tenantStatusClass = match ($tenant->status()) {
                    'active' => 'badge-success',
                    'trial' => 'badge-warning',
                    'expired' => 'badge-danger',
                    default => 'badge-neutral',
                };
            @endphp

            <div class="grid gap-4 lg:grid-cols-3">
                {{-- Informasi mitra --}}
                <div class="card p-5">
                    <h3 class="card-title">Informasi Mitra</h3>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-muted">Kode</dt>
                            <dd class="font-semibold text-ink">{{ $tenant->code }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-muted">Tipe</dt>
                            <dd class="font-semibold text-ink">{{ $tenant->typeLabel() }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-muted">Status</dt>
                            <dd><span class="{{ $tenantStatusClass }}">{{ $tenant->statusLabel() }}</span></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-muted">Paket</dt>
                            <dd class="font-semibold text-ink">{{ \Illuminate\Support\Str::headline((string) $tenant->subscription_plan) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-muted">Kuota pelanggan</dt>
                            <dd class="font-semibold text-ink">{{ number_format((int) $tenant->customer_quota, 0, ',', '.') }}</dd>
                        </div>
                    </dl>
                    <p class="mt-4 rounded-lg bg-canvas px-3 py-2 text-[11px] leading-relaxed text-ink-muted">
                        Semua query di halaman ini otomatis dibatasi ke
                        <span class="font-semibold text-ink">tenant_id = {{ $tenant->id }}</span>.
                    </p>
                </div>

                {{-- Tim mitra --}}
                <div class="card overflow-hidden lg:col-span-2">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title">Tim Mitra</h3>
                            <p class="mt-1 text-xs text-ink-muted">
                                {{ $stats['admins'] }} admin &middot; {{ $stats['petugas'] }} petugas
                            </p>
                        </div>
                        <a href="{{ route('admin.users.index') }}" class="text-xs font-semibold text-primary hover:underline">
                            Lihat semua
                        </a>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="table-base">
                            <thead>
                                <tr>
                                    <th>Nama</th>
                                    <th>Peran</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($team as $member)
                                    <tr>
                                        <td>
                                            <div class="flex items-center gap-3">
                                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-canvas text-xs font-bold text-ink-muted">
                                                    {{ $member->initials() }}
                                                </span>
                                                <div>
                                                    <p class="font-semibold text-ink">{{ $member->name }}</p>
                                                    <p class="text-xs text-ink-muted">{{ $member->email }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="{{ $member->isAdmin() ? 'badge-warning' : 'badge-neutral' }}">
                                                {{ $member->roleLabel() }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="{{ $member->isActive() ? 'badge-success' : 'badge-danger' }}">
                                                {{ $member->isActive() ? 'Aktif' : 'Nonaktif' }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="py-8 text-center text-ink-muted">Belum ada anggota tim.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection

