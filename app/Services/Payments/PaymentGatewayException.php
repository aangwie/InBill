<?php

namespace App\Services\Payments;

use RuntimeException;

/**
 * Kegagalan komunikasi dengan payment gateway.
 *
 * Pesan pengguna dipisahkan dari detail teknis agar kredensial
 * (server key / secret key) tidak pernah ikut tampil di UI maupun log.
 */
class PaymentGatewayException extends RuntimeException
{
    protected string $userMessage;

    public static function notConfigured(string $provider): self
    {
        $exception = new self('Kredensial gateway belum diatur: '.$provider);
        $exception->userMessage = sprintf(
            'Payment gateway "%s" belum dikonfigurasi. Hubungi Super Admin untuk mengisi kredensial.',
            ucfirst($provider)
        );

        return $exception;
    }

    public static function chargeFailed(string $provider, string $detail): self
    {
        $exception = new self(sprintf('Gagal membuat charge %s: %s', $provider, $detail));
        $exception->userMessage = sprintf(
            'Gagal membuat permintaan pembayaran ke %s. Silakan coba lagi beberapa saat lagi.',
            ucfirst($provider)
        );

        return $exception;
    }

    public static function invalidSignature(string $provider): self
    {
        $exception = new self('Signature webhook tidak valid untuk '.$provider);
        $exception->userMessage = 'Signature webhook tidak valid.';

        return $exception;
    }

    public function userMessage(): string
    {
        return $this->userMessage ?? 'Terjadi kesalahan pada payment gateway.';
    }
}
