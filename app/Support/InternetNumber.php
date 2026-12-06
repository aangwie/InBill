<?php

namespace App\Support;

/**
 * Aturan format nomor internet pelanggan.
 *
 * Nomor internet = **kode mitra 3 digit + 8 digit angka** (total 11 digit),
 * contoh: mitra `001` dengan urutan `42` menjadi `00100000042`.
 *
 * Kode mitra menjadi prefiks sehingga nomor antar mitra tidak mungkin bentrok,
 * sementara 8 digit terakhir menjadi urutan pelanggan di dalam mitra tersebut.
 * Kelas ini murni perhitungan string (tanpa akses database).
 */
final class InternetNumber
{
    /** Panjang kode mitra (digit). */
    public const CODE_LENGTH = 3;

    /** Panjang bagian urutan pelanggan (digit). */
    public const DIGITS_LENGTH = 8;

    /** Panjang total nomor internet. */
    public const LENGTH = self::CODE_LENGTH + self::DIGITS_LENGTH;

    /** Urutan terbesar yang masih dapat ditampung 8 digit. */
    public const MAX_DIGITS = 99999999;

    /**
     * Hanya angka dari sebuah nilai (spasi, titik, dan tanda hubung dibuang).
     */
    public static function digitsOnly(?string $value): string
    {
        return preg_replace('/\D+/', '', (string) $value) ?? '';
    }

    /**
     * Kode mitra 3 digit yang sah.
     */
    public static function isValidCode(?string $code): bool
    {
        return preg_match('/^\d{'.self::CODE_LENGTH.'}$/', (string) $code) === 1;
    }

    /**
     * Susun nomor lengkap dari kode mitra + urutan.
     */
    public static function format(string $code, int|string $digits): string
    {
        return $code.str_pad(self::digitsOnly((string) $digits), self::DIGITS_LENGTH, '0', STR_PAD_LEFT);
    }

    /**
     * Ubah masukan admin menjadi nomor lengkap.
     *
     * Menerima urutan 1–8 digit (otomatis dipadkan) maupun nomor lengkap 11
     * digit. Panjang 9–10 digit dianggap ambigu dan ditolak, begitu pula nomor
     * lengkap yang tidak diawali kode mitra.
     */
    public static function compose(string $code, ?string $input): ?string
    {
        if (! self::isValidCode($code)) {
            return null;
        }

        $digits = self::digitsOnly($input);

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) <= self::DIGITS_LENGTH) {
            return self::format($code, $digits);
        }

        if (strlen($digits) === self::LENGTH && str_starts_with($digits, $code)) {
            return $digits;
        }

        return null;
    }

    /**
     * Nomor lengkap dengan format yang benar (11 digit).
     */
    public static function isValid(?string $number): bool
    {
        return preg_match('/^\d{'.self::LENGTH.'}$/', (string) $number) === 1;
    }

    /**
     * Kode mitra pada sebuah nomor internet.
     */
    public static function codeOf(?string $number): ?string
    {
        if (! self::isValid($number)) {
            return null;
        }

        return substr((string) $number, 0, self::CODE_LENGTH);
    }

    /**
     * Bagian urutan (8 digit) pada sebuah nomor internet.
     */
    public static function digitsOf(?string $number): ?int
    {
        if (! self::isValid($number)) {
            return null;
        }

        return (int) substr((string) $number, self::CODE_LENGTH);
    }

    /**
     * Format tampilan: `001 00000042` agar mudah dibaca admin/pelanggan.
     */
    public static function pretty(?string $number): string
    {
        if (! self::isValid($number)) {
            return (string) $number;
        }

        return substr((string) $number, 0, self::CODE_LENGTH).' '.substr((string) $number, self::CODE_LENGTH);
    }

    /**
     * Nilai siap isi untuk input 8 digit.
     *
     * Menerima nilai apa pun (8 digit, 11 digit, atau kosong) dan selalu
     * mengembalikan tepat `$length` digit agar input tidak pernah berisi lebih
     * dari 8 karakter. Nilai kosong dikembalikan sebagai string kosong supaya
     * placeholder form tetap tampil.
     */
    public static function inputDigits(?string $value, int $length = self::DIGITS_LENGTH): string
    {
        $digits = self::digitsOnly($value);

        if ($digits === '') {
            return '';
        }

        return str_pad(substr($digits, -$length), $length, '0', STR_PAD_LEFT);
    }
}
