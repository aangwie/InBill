<?php

namespace App\Console\Commands;

use App\Services\Payments\PaymentService;
use Illuminate\Console\Command;

/**
 * Menandai pembayaran gateway yang melewati masa berlaku sebagai `expired`.
 *
 * Webhook tetap jalur utama; command ini menjaga data tetap rapi bila
 * notifikasi expire dari gateway tidak pernah sampai.
 */
class ExpirePendingPayments extends Command
{
    protected $signature = 'payments:expire-pending';

    protected $description = 'Menandai pembayaran gateway pending yang sudah kedaluwarsa';

    public function handle(PaymentService $payments): int
    {
        $count = $payments->expireStalePending();

        $this->info($count.' pembayaran gateway ditandai kedaluwarsa.');

        return self::SUCCESS;
    }
}
