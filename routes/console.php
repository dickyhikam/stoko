<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Jalankan setiap hari jam 06:00 — update status & kirim reminder
Schedule::command('subscriptions:process')->dailyAt('06:00');

// Cadangan webhook Midtrans: cek pembayaran pending tiap 10 menit
Schedule::command('payments:sync')->everyTenMinutes()->withoutOverlapping();
