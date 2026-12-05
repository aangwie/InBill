<?php

namespace App\Exceptions;

use App\Models\Router;
use RuntimeException;

/**
 * Kegagalan komunikasi dengan perangkat MikroTik.
 *
 * Pesan untuk pengguna dibuat terpisah dari detail teknis agar kredensial
 * (username/password API) tidak pernah ikut tampil pada UI maupun log aplikasi.
 */
class MikroTikException extends RuntimeException
{
    protected string $userMessage;

    public static function unreachable(Router $router, string $detail = ''): self
    {
        $exception = new self(sprintf(
            'Gagal terhubung ke %s (%s): %s',
            $router->name,
            $router->endpointLabel(),
            $detail !== '' ? $detail : 'tidak ada detail'
        ));

        $exception->userMessage = sprintf(
            'Tidak dapat terhubung ke router "%s" (%s). Periksa IP/DDNS, port API, dan pastikan service API aktif di router.',
            $router->name,
            $router->endpointLabel()
        );

        return $exception;
    }

    public static function inactive(Router $router): self
    {
        $exception = new self('Router nonaktif: '.$router->name);
        $exception->userMessage = sprintf('Router "%s" sedang dinonaktifkan.', $router->name);

        return $exception;
    }

    public static function missingCredentials(Router $router): self
    {
        $exception = new self('Kredensial API kosong untuk router: '.$router->name);
        $exception->userMessage = sprintf(
            'Kredensial API router "%s" belum lengkap. Isi ulang password API.',
            $router->name
        );

        return $exception;
    }

    public function userMessage(): string
    {
        return $this->userMessage ?? 'Terjadi kesalahan saat berkomunikasi dengan router MikroTik.';
    }
}
