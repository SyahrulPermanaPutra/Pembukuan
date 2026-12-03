<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Di VPS (cron menjalankan schedule:run). Di hosting cPanel jalankan perintahnya langsung dari Cron Jobs.
Schedule::command('absensi:prune-photos')->dailyAt('03:15');
Schedule::command('jadwal:auto-generate')->hourly();
Schedule::command('stok:sync-pos-sales')->dailyAt('02:30');
Schedule::command('stok:rekap-degan')->dailyAt('00:00');
