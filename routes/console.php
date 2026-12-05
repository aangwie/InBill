<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduler Tagihan
|--------------------------------------------------------------------------
| Dijalankan setiap hari oleh cron server:
|
|   * * * * * cd /path/ke/inbill && php artisan schedule:run >> /dev/null 2>&1
|
| `invoices:generate` hanya memproses mitra yang tanggal jatuh temponya
| (settings.billing_due_day, default tanggal 1) sama dengan hari ini.
*/
Schedule::command('invoices:generate')
    ->dailyAt('01:00')
    ->withoutOverlapping()
    ->description('Membuat tagihan bulanan mitra sesuai tanggal jatuh tempo');

// Penanda tunggakan dijalankan setelah pembuatan tagihan.
Schedule::command('invoices:mark-overdue')
    ->dailyAt('01:15')
    ->withoutOverlapping()
    ->description('Menandai tagihan yang melewati jatuh tempo sebagai overdue');

// Jaga data pembayaran gateway tetap rapi bila notifikasi expire tidak masuk.
Schedule::command('payments:expire-pending')
    ->hourly()
    ->withoutOverlapping()
    ->description('Menandai pembayaran gateway pending yang kedaluwarsa');
