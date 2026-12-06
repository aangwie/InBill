<?php

namespace App\Services\WhatsApp;

use Illuminate\Support\Str;

/**
 * Kesimpulan dari log internal gateway WhatsApp.
 *
 * Gateway Baileys dapat "macet" pada tahap `initializing` tanpa pernah
 * menghasilkan QR. Log-nya (`GET /logs/{device}`) memuat penyebab sebenarnya,
 * sehingga aplikasi tidak perlu menampilkan status menggantung tanpa akhir.
 */
final class GatewayDiagnosis
{
    /** Gateway belum/tidak menghasilkan QR, tetapi tidak ada indikasi kegagalan. */
    public const CODE_WAITING = 'waiting';

    /** WhatsApp menolak handshake (kode 405) — masalah di server gateway. */
    public const CODE_WA_REJECTED = 'wa_rejected';

    /** Sesi sudah logout dari ponsel (kode 401). */
    public const CODE_LOGGED_OUT = 'logged_out';

    /** Sesi dipakai perangkat lain (kode 440 / Connection Replaced). */
    public const CODE_REPLACED = 'replaced';

    /** Gateway gagal menyiapkan sesi (mis. folder auth tidak dapat ditulis). */
    public const CODE_INIT_ERROR = 'init_error';

    public function __construct(
        public readonly string $code,
        public readonly string $message,
        public readonly bool $blocked = false,
        public readonly ?string $detail = null,
    ) {}

    /**
     * Analisis kumpulan log gateway.
     *
     * @param  list<string>  $logs
     */
    public static function fromLogs(array $logs, ?string $rawStatus = null): self
    {
        $text = Str::lower(implode("\n", $logs));

        // WhatsApp menolak WebSocket upgrade → tidak akan pernah ada QR.
        if (str_contains($text, 'status: 405') || str_contains($text, 'status:405')) {
            return new self(
                code: self::CODE_WA_REJECTED,
                message: 'WhatsApp menolak koneksi dari server gateway (kode 405), sehingga QR tidak akan pernah muncul. '
                    .'Perbaiki di sisi gateway: pakai versi Baileys yang sesuai library, ganti browser signature, '
                    .'atau pindahkan gateway ke IP/jaringan lain (IP hosting sering diblokir WhatsApp).',
                blocked: true,
                detail: self::lastLine($logs, '405'),
            );
        }

        if (str_contains($text, 'status: 401') || str_contains($text, 'logged out')) {
            return new self(
                code: self::CODE_LOGGED_OUT,
                message: 'Sesi WhatsApp sudah logout dari ponsel. Tekan "Muat Ulang QR" untuk menautkan ulang perangkat.',
                blocked: true,
                detail: self::lastLine($logs, '401'),
            );
        }

        if (str_contains($text, 'status: 440') || str_contains($text, 'connection replaced')) {
            return new self(
                code: self::CODE_REPLACED,
                message: 'Sesi diambil alih perangkat lain (kode 440). Tutup WhatsApp Web/desktop lain lalu minta QR baru.',
                blocked: true,
                detail: self::lastLine($logs, '440'),
            );
        }

        if (preg_match('/init error:\s*(.+)$/im', implode("\n", $logs), $matches) === 1) {
            return new self(
                code: self::CODE_INIT_ERROR,
                message: 'Gateway gagal menyiapkan sesi: '.trim($matches[1]),
                blocked: true,
                detail: trim($matches[1]),
            );
        }

        return new self(
            code: self::CODE_WAITING,
            message: 'Gateway sedang menyiapkan QR.',
            blocked: false,
            detail: $rawStatus,
        );
    }

    /**
     * Baris log terakhir yang memuat penanda tertentu.
     *
     * @param  list<string>  $logs
     */
    protected static function lastLine(array $logs, string $needle): ?string
    {
        $found = null;

        foreach ($logs as $line) {
            if (stripos($line, $needle) !== false) {
                $found = $line;
            }
        }

        return $found;
    }
}
