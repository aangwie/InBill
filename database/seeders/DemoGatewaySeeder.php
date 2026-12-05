<?php

namespace Database\Seeders;

use App\Models\PaymentGatewaySetting;
use Illuminate\Database\Seeder;

/**
 * Menyiapkan baris pengaturan payment gateway (tanpa kredensial).
 *
 * Super Admin tinggal membuka menu "Payment Gateway" untuk mengisi kredensial
 * Midtrans/Xendit, lalu menandai salah satunya sebagai gateway aktif.
 */
class DemoGatewaySeeder extends Seeder
{
    public function run(): void
    {
        foreach (PaymentGatewaySetting::providers() as $provider => $label) {
            PaymentGatewaySetting::query()->firstOrCreate(
                ['provider' => $provider],
                [
                    'display_name' => $label,
                    'is_production' => false,
                    'is_active' => false,
                ]
            );
        }
    }
}
