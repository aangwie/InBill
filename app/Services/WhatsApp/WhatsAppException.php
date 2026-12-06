<?php

namespace App\Services\WhatsApp;

use RuntimeException;

/**
 * Kegagalan komunikasi dengan gateway WhatsApp.
 *
 * Pesan pengguna dipisahkan dari detail teknis agar API key tidak pernah
 * tampil di UI maupun log aplikasi.
 */
class WhatsAppException extends RuntimeException
{
    protected string $userMessage;

    public static function notConfigured(): self
    {
        $exception = new self('Gateway WhatsApp belum dikonfigurasi Super Admin.');
        $exception->userMessage = 'Gateway WhatsApp belum aktif. Hubungi Super Admin untuk mengisi base URL gateway.';

        return $exception;
    }

    public static function requestFailed(string $detail): self
    {
        $exception = new self('Permintaan ke gateway WhatsApp gagal: '.$detail);
        $exception->userMessage = 'Gagal menghubungi gateway WhatsApp. Coba lagi beberapa saat lagi.';

        return $exception;
    }

    public static function sessionNotConnected(): self
    {
        $exception = new self('Sesi WhatsApp belum terhubung.');
        $exception->userMessage = 'WhatsApp belum terhubung. Lakukan scan QR terlebih dahulu.';

        return $exception;
    }

    public static function invalidPhone(): self
    {
        $exception = new self('Nomor WhatsApp tidak valid.');
        $exception->userMessage = 'Nomor WhatsApp pelanggan tidak valid atau belum diisi.';

        return $exception;
    }

    public function userMessage(): string
    {
        return $this->userMessage ?? 'Terjadi kesalahan pada gateway WhatsApp.';
    }
}
