<?php

namespace App\Console\Commands;

use App\Actions\Stock\ExpireComponents;
use Illuminate\Console\Command;

class ExpireBloodStock extends Command
{
    protected $signature = 'stock:expire';

    protected $description = 'Tandai produk darah yang melewati tanggal kedaluwarsa (karantina/rilis) melalui ledger stok';

    public function handle(ExpireComponents $expire): int
    {
        $count = $expire->handle();
        $this->components->info("{$count} kantong ditandai kedaluwarsa.");

        return self::SUCCESS;
    }
}
