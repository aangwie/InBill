<?php

namespace App\Services\Payments;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis pada modul klaim (settlement).
 *
 * Pesannya aman ditampilkan langsung ke pengguna.
 */
class SettlementException extends RuntimeException
{
    public static function alreadyOpen(string $periodLabel): self
    {
        return new self(sprintf(
            'Sudah ada klaim berjalan untuk periode %s. Selesaikan atau tunggu peninjauan Super Admin.',
            $periodLabel
        ));
    }

    public static function nothingToClaim(string $periodLabel): self
    {
        return new self(sprintf(
            'Tidak ada pembayaran payment gateway yang belum diklaim pada periode %s. '
            .'Pembayaran tunai/transfer manual tidak perlu diklaim.',
            $periodLabel
        ));
    }

    public static function notSubmitted(): self
    {
        return new self('Hanya klaim berstatus "Diajukan" yang dapat ditinjau.');
    }

    public static function notApproved(): self
    {
        return new self('Hanya klaim berstatus "Disetujui" yang dapat ditandai sudah ditransfer.');
    }

    public static function alreadyFinalized(): self
    {
        return new self('Klaim ini sudah selesai dan tidak dapat diubah lagi.');
    }
}
