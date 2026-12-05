<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Sesi Berakhir (419) · {{ config('app.name', 'InBill') }}</title>
    {{--
        Halaman ini sengaja mandiri (tanpa @vite) agar tetap tampil walau
        aset gagal dimuat — inilah kondisi darurat saat sesi sudah hilang.
    --}}
    <style>
        :root {
            --surface: #ffffff;
            --canvas: #f8f9fa;
            --line: #e6e8eb;
            --primary: #d32f2f;
            --accent: #f57c00;
            --ink: #1f2933;
            --muted: #5f6b76;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background: var(--canvas);
            color: var(--ink);
            font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .card {
            width: 100%;
            max-width: 30rem;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 1rem;
            padding: 2rem;
            box-shadow: 0 1px 2px rgba(31, 41, 51, .06), 0 10px 30px -18px rgba(31, 41, 51, .28);
            text-align: center;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            padding: .3rem .7rem;
            border-radius: 999px;
            background: #fdecec;
            color: var(--primary);
            font-size: .75rem;
            font-weight: 700;
            letter-spacing: .06em;
            text-transform: uppercase;
        }

        .icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 3.5rem;
            height: 3.5rem;
            margin: 1.25rem auto 0;
            border-radius: 1rem;
            background: #fff3e6;
            color: var(--accent);
        }

        h1 {
            margin: 1rem 0 .5rem;
            font-size: 1.35rem;
            line-height: 1.3;
        }

        p {
            margin: 0;
            font-size: .9rem;
            line-height: 1.6;
            color: var(--muted);
        }

        .hint {
            margin-top: 1.25rem;
            padding: .75rem 1rem;
            border-radius: .75rem;
            background: var(--canvas);
            font-size: .8rem;
            text-align: left;
            color: var(--muted);
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: .5rem;
            margin-top: 1.5rem;
        }

        .btn {
            flex: 1 1 10rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: .7rem 1rem;
            border-radius: .75rem;
            border: 1px solid transparent;
            font-size: .875rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: background-color .15s ease, color .15s ease;
        }

        .btn-accent {
            background: var(--accent);
            color: #fff;
        }

        .btn-accent:hover { background: #ff6d00; }

        .btn-ghost {
            background: var(--surface);
            border-color: var(--line);
            color: var(--muted);
        }

        .btn-ghost:hover { background: var(--canvas); color: var(--ink); }

        footer {
            margin-top: 1.5rem;
            font-size: .75rem;
            color: var(--muted);
        }
    </style>
</head>
<body>
<main class="card">
    <span class="badge">Error 419</span>

    <div class="icon" aria-hidden="true">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 7v5l3 2"/>
        </svg>
    </div>

    <h1>Sesi Anda telah berakhir</h1>

    <p>
        Halaman ini sudah kedaluwarsa karena terlalu lama tidak ada aktivitas,
        sehingga token keamanan (CSRF) tidak lagi valid.
        Data yang belum dikirim tidak tersimpan.
    </p>

    <div class="hint">
        <strong>Yang bisa dilakukan:</strong><br>
        1. Muat ulang halaman lalu ulangi pengisian form.<br>
        2. Pastikan cookie browser tidak diblokir untuk situs ini.<br>
        3. Bila sering terjadi, minta admin menaikkan <code>SESSION_LIFETIME</code>.
    </div>

    <div class="actions">
        <button type="button" class="btn btn-accent" onclick="window.location.reload()">
            Muat Ulang Halaman
        </button>
        <a class="btn btn-ghost" href="{{ url('/login') }}">Masuk Kembali</a>
    </div>

    <footer>&copy; {{ date('Y') }} {{ config('app.name', 'InBill') }}</footer>
</main>
</body>
</html>
