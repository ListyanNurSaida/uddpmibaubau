<?php

namespace App\Services\Stock;

use App\Models\BloodComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Urutan pengambilan kantong sesuai kebijakan (FEFO/FIFO) di Pengaturan Stok.
 */
class StockPicker
{
    public function policy(): string
    {
        return config('udd.stock.picking_policy') === 'fifo' ? 'fifo' : 'fefo';
    }

    /**
     * @return Builder<BloodComponent>
     */
    public function query(int $componentTypeId, ?string $abo, ?string $rh): Builder
    {
        $query = BloodComponent::query()->available()->where('component_type_id', $componentTypeId)->where('abo', $abo)->where('rh', $rh);

        return $this->policy() === 'fifo'
            ? $query->orderBy('produced_at')->orderBy('expires_at')->orderBy('id')
            : $query->orderBy('expires_at')->orderBy('produced_at')->orderBy('id');
    }

    /**
     * @return Collection<int, BloodComponent>
     */
    public function candidates(int $componentTypeId, ?string $abo, ?string $rh, int $limit = 10): Collection
    {
        return $this->query($componentTypeId, $abo, $rh)->limit($limit)->get();
    }

    /**
     * Kantong yang seharusnya diambil lebih dulu dibanding $component, bila ada.
     */
    public function preferredOver(BloodComponent $component): ?BloodComponent
    {
        $first = $this->query($component->component_type_id, $component->abo, $component->rh)->first();

        return $first !== null && ! $first->is($component) ? $first : null;
    }
}
