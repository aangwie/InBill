<?php

namespace App\Services\Payments;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis pada modul pembayaran.
 *
 * Pesannya aman ditampilkan langsung ke pengguna (Web Admin maupun API).
 */
class PaymentException extends RuntimeException
{
    public static function invoiceAlreadyPaid(): self
    {
        return new self('Tagihan ini sudah lunas.');
    }

    public static function nothingToPay(): self
    {
        return new self('Tagihan ini tidak memiliki sisa yang perlu dibayar.');
    }

    public static function amountMustBePositive(): self
    {
        return new self('Nominal pembayaran harus lebih besar dari nol.');
    }

    public static function amountExceedsOutstanding(float $outstanding): self
    {
        return new self(sprintf(
            'Nominal pembayaran melebihi sisa tagihan (Rp %s).',
            number_format($outstanding, 0, ',', '.')
        ));
    }

    public static function invalidChannel(string $channel): self
    {
        return new self('Kanal pembayaran tidak dikenal: '.$channel);
    }

    public static function invalidMethod(string $method): self
    {
        return new self('Metode pembayaran tidak dikenal: '.$method);
    }

    public static function paymentNotPending(): self
    {
        return new self('Pembayaran ini sudah tidak berstatus menunggu.');
    }
}
