<?php

namespace App\Console\Commands;

use App\Services\Stock\StockAnnouncementService;
use Illuminate\Console\Command;

class ExpireStockAnnouncements extends Command
{
    protected $signature = 'stock:expire-announcements';

    protected $description = 'Nonaktifkan pengumuman kebutuhan stok yang kedaluwarsa dan evaluasi pemenuhan stok untuk ditinjau';

    public function handle(StockAnnouncementService $service): int
    {
        $result = $service->reconcileLifecycle();

        $this->info("Kedaluwarsa: {$result['expired']}, perlu tinjau: {$result['reviewed']}, nonaktif otomatis: {$result['auto_archived']}.");

        return self::SUCCESS;
    }
}
