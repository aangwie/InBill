<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Masuk') · {{ config('app.name', 'InBill') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full">
<div class="grid min-h-screen lg:grid-cols-2">
    {{-- Panel branding --}}
    <section class="relative hidden flex-col justify-between overflow-hidden bg-primary p-10 text-white lg:flex">
        <div class="absolute -top-24 -right-24 size-80 rounded-full bg-white/10"></div>
        <div class="absolute -bottom-32 -left-16 size-96 rounded-full bg-accent/30 blur-2xl"></div>

        <div class="relative flex items-center gap-3">
            <span class="flex size-10 items-center justify-center rounded-xl bg-white text-sm font-bold text-primary">IB</span>
            <div class="leading-tight">
                <p class="text-sm font-bold">{{ config('app.name', 'InBill') }}</p>
                <p class="text-[11px] text-white/70">SaaS Tagihan Internet</p>
            </div>
        </div>

        <div class="relative max-w-md">
            <h2 class="text-3xl font-bold leading-tight">
                Satu platform untuk semua mitra<br>ISP &amp; RT/RW Net.
            </h2>
            <p class="mt-4 text-sm leading-relaxed text-white/80">
                Kelola tagihan, tunggakan, dan sinkronisasi MikroTik dari satu dashboard —
                dengan data setiap mitra yang terisolasi aman.
            </p>

            <ul class="mt-8 space-y-3 text-sm">
                <li class="flex items-center gap-3">
                    <span class="flex size-6 items-center justify-center rounded-full bg-white/15 text-[11px] font-bold">1</span>
                    Multi-tenant: data antar mitra tidak pernah bercampur.
                </li>
                <li class="flex items-center gap-3">
                    <span class="flex size-6 items-center justify-center rounded-full bg-white/15 text-[11px] font-bold">2</span>
                    Peran Super Admin, Admin Mitra, dan Petugas.
                </li>
                <li class="flex items-center gap-3">
                    <span class="flex size-6 items-center justify-center rounded-full bg-white/15 text-[11px] font-bold">3</span>
                    API siap dipakai aplikasi Flutter.
                </li>
            </ul>
        </div>

        <p class="relative text-xs text-white/60">&copy; {{ now()->year }} {{ config('app.name', 'InBill') }}</p>
    </section>

    {{-- Panel form --}}
    <section class="flex items-center justify-center px-4 py-12 sm:px-8">
        <div class="w-full max-w-md">
            <div class="mb-8 flex items-center gap-3 lg:hidden">
                <span class="flex size-10 items-center justify-center rounded-xl bg-primary text-sm font-bold text-white">IB</span>
                <div class="leading-tight">
                    <p class="text-sm font-bold text-ink">{{ config('app.name', 'InBill') }}</p>
                    <p class="text-[11px] text-ink-muted">SaaS Tagihan Internet</p>
                </div>
            </div>

            @yield('content')
        </div>
    </section>
</div>
</body>
</html>
