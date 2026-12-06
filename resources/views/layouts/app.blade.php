<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ config('app.name', 'InBill') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full">
@php
    /** @var \App\Models\User|null $currentUser */
    $currentUser = auth()->user();
    $activeTenant = app(\App\Support\TenantContext::class)->tenant();
@endphp

<div class="flex min-h-screen">
    {{-- Sidebar --}}
    <aside class="hidden w-64 shrink-0 flex-col border-r border-line bg-surface lg:flex">
        <div class="flex h-16 items-center gap-3 border-b border-line px-5">
            <span class="flex size-9 items-center justify-center rounded-xl bg-primary text-sm font-bold text-white">IB</span>
            <div class="leading-tight">
                <p class="text-sm font-bold tracking-tight text-ink">{{ config('app.name', 'InBill') }}</p>
                <p class="text-[11px] font-medium text-ink-muted">SaaS Tagihan Internet</p>
            </div>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
            <p class="px-3 pb-1 text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Menu Utama</p>

            <a href="{{ route('admin.dashboard') }}"
               class="nav-link {{ request()->routeIs('admin.dashboard') ? 'nav-link-active' : '' }}">
                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M3.75 10.5 12 3.75l8.25 6.75V20.25a.75.75 0 0 1-.75.75h-4.5v-6h-6v6h-4.5a.75.75 0 0 1-.75-.75V10.5Z"/>
                </svg>
                Dashboard
            </a>

            <a href="{{ route('admin.users.index') }}"
               class="nav-link {{ request()->routeIs('admin.users.*') ? 'nav-link-active' : '' }}">
                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M15 19.5a3.75 3.75 0 0 0-7.5 0M12 12.75a3.75 3.75 0 1 0 0-7.5 3.75 3.75 0 0 0 0 7.5Z"/>
                </svg>
                Pengguna
            </a>

            @if ($currentUser?->isSuperAdmin())
                <a href="{{ route('admin.tenants.index') }}"
                   class="nav-link {{ request()->routeIs('admin.tenants.*') ? 'nav-link-active' : '' }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M2.25 21h19.5M4.5 21V7.5L12 3l7.5 4.5V21M9 21v-4.5h6V21"/>
                    </svg>
                    Mitra / Tenant
                </a>
            @endif

            <p class="px-3 pt-5 pb-1 text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Tagihan</p>

            @can('customers.view')
                <a href="{{ route('admin.customers.index') }}"
                   class="nav-link {{ request()->routeIs('admin.customers.*') ? 'nav-link-active' : '' }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M15 19.5a3.75 3.75 0 0 0-7.5 0M12 12.75a3.75 3.75 0 1 0 0-7.5 3.75 3.75 0 0 0 0 7.5Z"/>
                    </svg>
                    Pelanggan
                </a>
            @endcan

            @can('packages.view')
                <a href="{{ route('admin.packages.index') }}"
                   class="nav-link {{ request()->routeIs('admin.packages.*') ? 'nav-link-active' : '' }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z"/>
                    </svg>
                    Paket Internet
                </a>
            @endcan

            @can('invoices.view')
                <a href="{{ route('admin.invoices.index') }}"
                   class="nav-link {{ request()->routeIs('admin.invoices.*') ? 'nav-link-active' : '' }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25M6 21h12a1.5 1.5 0 0 0 1.5-1.5V6.75A1.5 1.5 0 0 0 18 5.25H6A1.5 1.5 0 0 0 4.5 6.75v12.75A1.5 1.5 0 0 0 6 21Z"/>
                    </svg>
                    Tagihan
                </a>

                <a href="{{ route('admin.arrears.index') }}"
                   class="nav-link {{ request()->routeIs('admin.arrears.*') ? 'nav-link-active' : '' }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M12 9v3.75m0 3.75h.008M10.34 3.94 2.7 17.06A1.5 1.5 0 0 0 4 19.5h16a1.5 1.5 0 0 0 1.3-2.44L13.66 3.94a1.5 1.5 0 0 0-2.6 0Z"/>
                    </svg>
                    Tunggakan
                </a>

                <a href="{{ route('admin.payments.index') }}"
                   class="nav-link {{ request()->routeIs('admin.payments.*') ? 'nav-link-active' : '' }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z"/>
                    </svg>
                    Pembayaran
                </a>
            @endcan

            @can('routers.view')
                <a href="{{ route('admin.routers.index') }}"
                   class="nav-link {{ request()->routeIs('admin.routers.*') ? 'nav-link-active' : '' }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M8.25 3h7.5m-9 3.75h10.5m-12 4.5h13.5M4.5 21h15a1.5 1.5 0 0 0 1.5-1.5V9a1.5 1.5 0 0 0-1.5-1.5h-15A1.5 1.5 0 0 0 3 9v10.5A1.5 1.5 0 0 0 4.5 21Z"/>
                    </svg>
                    Router MikroTik
                </a>
            @endcan

            {{-- Klaim dana gateway: admin mengajukan, superadmin meninjau --}}
            @can('settlements.view')
                @unless ($currentUser?->isSuperAdmin())
                    <p class="px-3 pt-5 pb-1 text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Klaim Dana</p>

                    <a href="{{ route('admin.claims.index') }}"
                       class="nav-link {{ request()->routeIs('admin.claims.*') ? 'nav-link-active' : '' }}">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M9 12h6m-6 3.75h6M9 8.25h6M6.75 3h10.5a1.5 1.5 0 0 1 1.5 1.5v15a1.5 1.5 0 0 1-1.5 1.5H6.75a1.5 1.5 0 0 1-1.5-1.5v-15A1.5 1.5 0 0 1 6.75 3Z"/>
                        </svg>
                        Klaim ke Super Admin
                    </a>
                @endunless
            @endcan

            {{-- Notifikasi WhatsApp: satu sesi per mitra, bukan milik platform --}}
            @can('whatsapp.view')
                @unless ($currentUser?->isSuperAdmin())
                    <p class="px-3 pt-5 pb-1 text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Notifikasi</p>

                    <a href="{{ route('admin.whatsapp.index') }}"
                       class="nav-link {{ request()->routeIs('admin.whatsapp.*') ? 'nav-link-active' : '' }}">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M20.25 8.511c.884.284 1.5 1.128 1.5 2.097v4.286c0 1.136-.847 2.1-1.98 2.193-.34.027-.68.052-1.02.072v3.091l-3-3c-1.354 0-2.694-.055-4.02-.163a2.115 2.115 0 0 1-.825-.242m9.345-8.334a2.126 2.126 0 0 0-.476-.095 48.64 48.64 0 0 0-8.048 0c-1.131.094-1.976 1.057-1.976 2.192v4.286c0 .837.46 1.58 1.155 1.951m9.345-8.334V6.637c0-1.621-1.152-3.026-2.76-3.235A48.455 48.455 0 0 0 11.25 3c-2.115 0-4.198.137-6.24.402-1.608.209-2.76 1.614-2.76 3.235v6.226c0 1.621 1.152 3.026 2.76 3.235.577.075 1.157.14 1.74.194V21l4.155-4.155"/>
                        </svg>
                        WhatsApp
                    </a>
                @endunless
            @endcan

            @if ($currentUser?->isSuperAdmin())
                <a href="{{ route('admin.settlements.review.index') }}"
                   class="nav-link {{ request()->routeIs('admin.settlements.*') ? 'nav-link-active' : '' }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                    </svg>
                    Klaim Mitra
                </a>
            @endif

            {{-- Pengaturan platform (Super Admin) --}}
            @if ($currentUser?->isSuperAdmin())
                <p class="px-3 pt-5 pb-1 text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Platform</p>

                <a href="{{ route('admin.settings.gateway.index') }}"
                   class="nav-link {{ request()->routeIs('admin.settings.gateway.*') ? 'nav-link-active' : '' }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75"/>
                    </svg>
                    Payment Gateway
                </a>

                <a href="{{ route('admin.settings.whatsapp.index') }}"
                   class="nav-link {{ request()->routeIs('admin.settings.whatsapp.*') ? 'nav-link-active' : '' }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M20.25 8.511c.884.284 1.5 1.128 1.5 2.097v4.286c0 1.136-.847 2.1-1.98 2.193-.34.027-.68.052-1.02.072v3.091l-3-3c-1.354 0-2.694-.055-4.02-.163a2.115 2.115 0 0 1-.825-.242m9.345-8.334a2.126 2.126 0 0 0-.476-.095 48.64 48.64 0 0 0-8.048 0c-1.131.094-1.976 1.057-1.976 2.192v4.286c0 .837.46 1.58 1.155 1.951m9.345-8.334V6.637c0-1.621-1.152-3.026-2.76-3.235A48.455 48.455 0 0 0 11.25 3c-2.115 0-4.198.137-6.24.402-1.608.209-2.76 1.614-2.76 3.235v6.226c0 1.621 1.152 3.026 2.76 3.235.577.075 1.157.14 1.74.194V21l4.155-4.155"/>
                    </svg>
                    WhatsApp Gateway
                </a>

                <a href="{{ route('admin.settings.maintenance.index') }}"
                   class="nav-link {{ request()->routeIs('admin.settings.maintenance.*') ? 'nav-link-active' : '' }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M6.75 7.5l3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0 0 21 18V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v12a2.25 2.25 0 0 0 2.25 2.25Z"/>
                    </svg>
                    Pemeliharaan
                </a>
            @endif
        </nav>

        <div class="border-t border-line px-3 py-4">
            @if ($activeTenant)
                <div class="rounded-xl bg-canvas px-3 py-3">
                    <p class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Mitra Aktif</p>
                    <p class="mt-1 truncate text-sm font-semibold text-ink">{{ $activeTenant->name }}</p>
                    <p class="text-xs text-ink-muted">{{ $activeTenant->code }} · {{ $activeTenant->typeLabel() }}</p>
                </div>
            @else
                <div class="rounded-xl bg-primary-soft px-3 py-3">
                    <p class="text-[11px] font-semibold tracking-widest text-primary uppercase">Mode Platform</p>
                    <p class="mt-1 text-sm font-semibold text-ink">Akses lintas mitra</p>
                    <p class="text-xs text-ink-muted">Super Admin</p>
                </div>
            @endif
        </div>
    </aside>

    {{-- Kolom Konten --}}
    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-10 border-b border-line bg-surface/95 backdrop-blur">
            <div class="flex h-16 items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <div class="min-w-0">
                    <h1 class="truncate text-base font-semibold text-ink">@yield('heading', 'Dashboard')</h1>
                    <p class="truncate text-xs text-ink-muted">
                        @yield('subheading', $activeTenant?->name ?? 'Platform InBill')
                    </p>
                </div>

                <div class="flex items-center gap-3">
                    @if ($currentUser)
                        <div class="hidden text-right sm:block">
                            <p class="text-sm font-semibold text-ink">{{ $currentUser->name }}</p>
                            <p class="text-[11px] font-medium text-primary">{{ $currentUser->roleLabel() }}</p>
                        </div>
                        <span class="flex size-9 items-center justify-center rounded-full bg-primary-soft text-xs font-bold text-primary">
                            {{ $currentUser->initials() }}
                        </span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="btn-ghost !px-3 !py-2 text-xs">Keluar</button>
                        </form>
                    @endif
                </div>
            </div>
        </header>

        <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
            @if (session('csrf_expired'))
                <div class="mb-5 flex items-start gap-3 rounded-xl border border-accent/30 bg-accent-soft px-4 py-3 text-sm text-ink"
                     role="alert">
                    <svg class="mt-0.5 size-5 shrink-0 text-accent" fill="none" viewBox="0 0 24 24"
                         stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M12 9v3.75m0 3.75h.008M10.34 3.94 2.7 17.06A1.5 1.5 0 0 0 4 19.5h16a1.5 1.5 0 0 0 1.3-2.44L13.66 3.94a1.5 1.5 0 0 0-2.6 0Z"/>
                    </svg>
                    <div>
                        <p class="font-semibold text-ink">Sesi berakhir (419)</p>
                        <p class="mt-0.5 text-xs leading-relaxed text-ink-muted">{{ session('csrf_expired') }}</p>
                    </div>
                </div>
            @endif

            @if (session('status'))
                <div class="mb-5 flex items-start gap-3 rounded-xl border border-success/30 bg-success-soft px-4 py-3 text-sm text-success">
                    <svg class="mt-0.5 size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                    </svg>
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="border-t border-line px-4 py-4 text-xs text-ink-muted sm:px-6 lg:px-8">
            &copy; {{ now()->year }} {{ config('app.name', 'InBill') }} — Multi-tenant SaaS Tagihan Internet.
        </footer>
    </div>
</div>

@stack('scripts')
</body>
</html>
