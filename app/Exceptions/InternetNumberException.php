<?php

namespace App\Exceptions;

use App\Support\InternetNumber;
use RuntimeException;

/**
 * Pelanggaran aturan penomoran internet pelanggan.
 *
 * Pesan dibuat ramah pengguna karena dapat muncul pada form pelanggan, impor
 * MikroTik, maupun seeder.
 */
class InternetNumberException extends RuntimeException
{
    public static function invalidFormat(string $code): self
    {
        return new self(sprintf(
            'Nomor internet harus %d digit angka, diawali kode mitra %s (contoh: %s).',
            InternetNumber::LENGTH,
            $code,
            InternetNumber::format($code, 1),
        ));
    }

    public static function alreadyUsed(string $number): self
    {
        return new self(sprintf(
            'Nomor internet %s sudah pernah dipakai. Kode dan angka yang sudah terpakai tidak dapat digunakan lagi.',
            $number,
        ));
    }

    public static function exhausted(string $code): self
    {
        return new self(sprintf(
            'Kuota nomor internet untuk mitra %s sudah habis (maksimal %s nomor).',
            $code,
            number_format(InternetNumber::MAX_DIGITS, 0, ',', '.'),
        ));
    }

    public static function invalidTenantCode(string $code): self
    {
        return new self(sprintf('Kode mitra "%s" harus tepat %d digit angka.', $code, InternetNumber::CODE_LENGTH));
    }
}
