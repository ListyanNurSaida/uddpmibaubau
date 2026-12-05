<?php

namespace Database\Seeders;

use App\Services\MasterData\MasterDataCatalog;
use Illuminate\Database\Seeder;

class MasterDataSeeder extends Seeder
{
    /**
     * Hanya data baku (golongan darah ABO dan rhesus). Master lain diisi admin sesuai SOP.
     */
    public function run(MasterDataCatalog $catalog): void
    {
        $catalog->seed();
    }
}
