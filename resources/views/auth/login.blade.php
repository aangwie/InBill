@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
    <div class="card p-6 sm:p-8">
        <span class="badge-danger">Area Mitra</span>
        <h1 class="mt-3 text-xl font-bold tracking-tight text-ink">Masuk ke dashboard</h1>
        <p class="mt-1 text-sm text-ink-muted">
            Gunakan akun yang diberikan admin mitra Anda.
        </p>

        @if ($errors->any())
            <div class="mt-5 flex items-start gap-3 rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary">
                <svg class="mt-0.5 size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M12 9v3.75m0 3.75h.008M10.34 3.94 2.7 17.06A1.5 1.5 0 0 0 4 19.5h16a1.5 1.5 0 0 0 1.3-2.44L13.66 3.94a1.5 1.5 0 0 0-2.6 0Z"/>
                </svg>
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
            @csrf

            <div>
                <label for="email" class="field-label">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}"
                       class="field-input" placeholder="admin@mitra.test" required autofocus autocomplete="username">
            </div>

            <div>
                <label for="password" class="field-label">Kata Sandi</label>
                <input id="password" name="password" type="password"
                       class="field-input" placeholder="••••••••" required autocomplete="current-password">
            </div>

            <label for="remember" class="flex items-center gap-2 text-sm text-ink-muted">
                <input id="remember" name="remember" type="checkbox" value="1"
                       class="size-4 rounded border-line text-primary focus:ring-primary">
                Ingat saya di perangkat ini
            </label>

            <button type="submit" class="btn-accent w-full">Masuk</button>
        </form>

        @if (app()->isLocal())
            <div class="mt-6 rounded-xl bg-canvas px-4 py-3 text-xs text-ink-muted">
                <p class="mb-1 font-semibold text-ink">Akun demo (hasil seeder)</p>
                <p>superadmin@inbill.test &middot; admin@netindo.test &middot; petugas@netindo.test</p>
                <p>Kata sandi semua akun: <span class="font-semibold text-ink">password</span></p>
            </div>
        @endif
    </div>

    <p class="mt-6 text-center text-xs text-ink-muted">
        Aplikasi mobile? Gunakan endpoint <span class="font-semibold text-ink">POST /api/auth/login</span>.
    </p>

    <p class="mt-3 text-center text-xs">
        <a href="{{ route('home') }}" class="font-semibold text-primary hover:underline">
            &larr; Kembali ke cek status pembayaran
        </a>
    </p>
@endsection
