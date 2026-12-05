<?php

/*
|--------------------------------------------------------------------------
| Uji stok logistik pada transaksi bersamaan (MySQL/MariaDB)
|--------------------------------------------------------------------------
|
| Tidak dijalankan Pest (butuh banyak proses & database nyata). Jalankan pada
| database UJI yang kosong, JANGAN di database produksi:
|
|   php artisan migrate:fresh --database=... (database uji)
|   php tests/Concurrency/issue-logistic-stock.php setup      # stok awal 250
|   for i in $(seq 1 12); do php tests/Concurrency/issue-logistic-stock.php & done; wait
|   php tests/Concurrency/issue-logistic-stock.php check
|
| 12 proses × 25 retur vendor @1 unit = 300 percobaan terhadap stok 250:
| harus tepat 250 berhasil, 50 ditolak karena stok tidak cukup, saldo akhir 0,
| tidak ada saldo negatif, dan jumlah kartu stok = saldo lot.
|
*/

use App\Actions\Logistics\StockTransactionWorkflow;
use App\Models\LogisticItem;
use App\Models\LogisticMovement;
use App\Models\LogisticStockLot;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Services\Logistics\DocumentBook;
use App\Services\Logistics\InventoryLedger;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
    fwrite(STDERR, "Gunakan koneksi MySQL/MariaDB.\n");
    exit(1);
}

$mode = $argv[1] ?? 'run';

if ($mode === 'setup') {
    $user = User::query()->firstOrCreate(['email' => 'concurrency@udd.test'], ['name' => 'Uji', 'password' => bcrypt(str()->random(32))]);
    $warehouse = Warehouse::query()->firstOrCreate(['code' => 'UJI'], ['name' => 'Gudang uji']);
    Vendor::query()->firstOrCreate(['code' => 'UJI'], ['name' => 'Vendor uji']);
    $item = LogisticItem::query()->firstOrCreate(['code' => 'UJI-1'], ['name' => 'Barang uji']);
    $document = app(DocumentBook::class)->create('goods_receipt', ['warehouse_id' => $warehouse->id], [['item_id' => $item->id, 'quantity' => 250]], $user, 'posted');
    app(InventoryLedger::class)->post($document, [['item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'quantity' => 250, 'type' => 'goods_receipt']], $user);
    echo "setup ok\n";
    exit(0);
}

$item = LogisticItem::query()->where('code', 'UJI-1')->firstOrFail();
$warehouse = Warehouse::query()->where('code', 'UJI')->firstOrFail();

if ($mode === 'check') {
    $lot = (float) LogisticStockLot::query()->where('logistic_item_id', $item->id)->sum('quantity');
    $ledger = (float) LogisticMovement::query()->where('logistic_item_id', $item->id)->sum('quantity');
    $out = LogisticMovement::query()->where('logistic_item_id', $item->id)->where('type', 'vendor_return')->count();
    $negative = LogisticStockLot::query()->where('quantity', '<', 0)->count();
    echo "saldo lot={$lot} kartu stok={$ledger} retur berhasil={$out} lot negatif={$negative}\n";
    exit($lot === 0.0 && $ledger === 0.0 && $out === 250 && $negative === 0 ? 0 : 1);
}

$user = User::query()->where('email', 'concurrency@udd.test')->firstOrFail();
$vendor = Vendor::query()->where('code', 'UJI')->firstOrFail();
$workflow = app(StockTransactionWorkflow::class);
$ok = 0;
$refused = 0;

for ($i = 0; $i < 25; $i++) {
    try {
        $workflow->returnStock('vendor_return', ['warehouse_id' => $warehouse->id, 'vendor_id' => $vendor->id, 'purpose' => 'uji'], [['item_id' => $item->id, 'quantity' => 1]], $user);
        $ok++;
    } catch (ValidationException) {
        $refused++;
    }

    usleep(random_int(0, 2000));
}

echo "ok={$ok} ditolak={$refused}\n";
