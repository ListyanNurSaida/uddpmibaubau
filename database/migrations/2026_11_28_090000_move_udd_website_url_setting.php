<?php

use App\Services\Settings\SettingsRepository;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Alamat situs UDD sebelumnya tersimpan di kunci "udd.website", yang
 * bertabrakan dengan konten website publik "udd.website.*". Pindahkan ke
 * "udd.website_url" agar keduanya tidak saling menimpa.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->move('udd.website', 'udd.website_url');
    }

    public function down(): void
    {
        $this->move('udd.website_url', 'udd.website');
    }

    protected function move(string $from, string $to): void
    {
        if (DB::table('settings')->where('key', $to)->exists()) {
            return;
        }

        DB::table('settings')->where('key', $from)->update(['key' => $to]);
        Cache::forget(SettingsRepository::CACHE_KEY);
    }
};
