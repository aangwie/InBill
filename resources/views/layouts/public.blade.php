<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Cek Status Pembayaran') · {{ config('app.name', 'InBill') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full">
<header class="sticky top-0 z-20 border-b border-line bg-surface/95 backdrop-blur">
    <div class="mx-auto flex h-16 max-w-5xl items-center justify-between gap-4 px-4 sm:px-6">
        {{-- Merek --}}
        <a href="{{ route('home') }}" class="flex items-center gap-3">
            <span class="flex size-9 items-center justify-center rounded-xl bg-primary text-sm font-bold text-white">IB</span>
            <span class="leading-tight">
                <span class="block text-sm font-bold tracking-tight text-ink">{{ config('app.name', 'InBill') }}</span>
                <span class="block text-[11px] font-medium text-ink-muted">Cek Pembayaran Internet</span>
            </span>
        </a>

        <nav class="flex items-center gap-2 sm:gap-3">
            <a href="{{ route('home') }}"
               class="hidden text-sm font-medium text-ink-muted transition-colors hover:text-ink sm:block">
                Cek Pembayaran
            </a>

            {{-- Tombol menuju halaman login --}}
            <a href="{{ route('login') }}" class="btn-primary !px-4 !py-2 text-sm">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3-3H9m9 0-3-3m3 3-3 3"/>
                </svg>
                Masuk
            </a>
        </nav>
    </div>
</header>

<main class="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6 sm:py-12">
    @if (session('csrf_expired'))
        <div class="mb-6 flex items-start gap-3 rounded-xl border border-accent/30 bg-accent-soft px-4 py-3 text-sm text-ink"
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

    @yield('content')
</main>

<footer class="border-t border-line px-4 py-6 text-center text-xs text-ink-muted sm:px-6">
    &copy; {{ now()->year }} {{ config('app.name', 'InBill') }} — Layanan tagihan internet.
    Butuh bantuan? Hubungi admin mitra Anda.
</footer>
</body>
</html>
