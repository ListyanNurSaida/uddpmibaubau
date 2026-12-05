<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Penandaan kedaluwarsa stok darah. Jalankan scheduler: * * * * * php artisan schedule:run
 * (lihat docs/instalasi-deployment.md).
 */
Schedule::command('stock:expire')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('stock:expire-announcements')->everyFifteenMinutes()->withoutOverlapping();

/*
 * Pengingat tenggat disposisi surat (pagi hari, waktu UDD).
 */
Schedule::command('letters:remind-dispositions')->dailyAt('07:30')->withoutOverlapping();

/*
 * Ringkasan peringatan logistik (stok minimum, kedaluwarsa, aset, persetujuan).
 */
Schedule::command('logistics:alerts')->dailyAt('07:15')->withoutOverlapping();

/*
 * Backup database dan media otomatis terjadwal beserta pemangkasan retensi.
 */
Schedule::command('backup:run --tier=daily --media')->dailyAt('02:00')->withoutOverlapping();

/*
 * Pembersihan retensi file ekspor sementara dan arsip log audit melewati masa simpan.
 */
Schedule::command('retention:purge')->dailyAt('03:00')->withoutOverlapping();
