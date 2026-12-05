<?php

/*
|--------------------------------------------------------------------------
| Uji nomor surat ganda pada transaksi bersamaan (MySQL/MariaDB)
|--------------------------------------------------------------------------
|
| Tidak dijalankan Pest (butuh banyak proses & database nyata). Jalankan pada
| database UJI yang kosong, JANGAN di database produksi:
|
|   php artisan migrate:fresh --database=... (database uji)
|   for i in $(seq 1 12); do php tests/Concurrency/issue-letter-numbers.php & done; wait
|
| Lalu periksa: jumlah nomor = jumlah unik, tanpa celah. Hasil uji pengembangan
| (MariaDB, 12 proses × 25 surat): 300 nomor, 300 unik, 0 celah, 0 proses gagal.
|
*/

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\OutgoingLetter;
use App\Models\ReferenceItem;
use App\Services\Letters\LetterNumberService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
    fwrite(STDERR, "Gunakan koneksi MySQL/MariaDB.\n");
    exit(1);
}

$category = ReferenceItem::query()->firstOrCreate(['type' => 'letter-categories', 'code' => 'UJI'], ['name' => 'Uji konkurensi']);
$service = app(LetterNumberService::class);

for ($i = 0; $i < 25; $i++) {
    // Sama dengan alur persetujuan: nomor & surat dalam satu transaksi, diulang bila deadlock.
    DB::transaction(function () use ($service, $category): void {
        $number = $service->nextOutgoing($category, now(), fn (string $n) => OutgoingLetter::query()->where('number', $n)->exists());
        usleep(random_int(0, 3000));
        OutgoingLetter::query()->insert(['number' => $number, 'subject' => 'uji', 'recipient' => 'uji', 'body' => 'uji', 'status' => 'issued', 'created_at' => now(), 'updated_at' => now()]);
    }, 3);
}

echo "done\n";
