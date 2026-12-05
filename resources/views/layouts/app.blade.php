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

            <span class="nav-link cursor-not-allowed opacity-60" title="Segera hadir">
                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                </svg>
                Tunggakan
                <span class="badge-danger ml-auto">Soon</span>
            </span>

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
