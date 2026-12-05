<?php

namespace App\Actions\Stock;

use App\Models\BloodComponent;
use App\Services\Stock\StockLedger;

/**
 * Menandai produk yang melewati tanggal kedaluwarsa (karantina/rilis)
 * menjadi "kedaluwarsa" melalui ledger. Dijalankan terjadwal.
 */
class ExpireComponents
{
    public function __construct(protected StockLedger $ledger) {}

    public function handle(): int
    {
        $count = 0;

        BloodComponent::query()->whereIn('status', ['quarantine', 'released', 'reserved'])->where('expires_at', '<=', now())->orderBy('id')
            ->each(function (BloodComponent $component) use (&$count): void {
                $this->ledger->move($component, 'expire', 'expired', ['quarantine', 'released', 'reserved'], null, [
                    'reason' => 'Melewati tanggal kedaluwarsa.',
                    'component' => ['released_by' => null, 'released_at' => null, 'status_reason' => 'Kedaluwarsa'],
                ]);
                $count++;
            });

        return $count;
    }
}
