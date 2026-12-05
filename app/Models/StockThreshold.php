<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ambang stok per golongan darah (component_type_id null = total semua komponen).
 *
 * @property int|null $component_type_id
 * @property string $abo
 * @property int $critical_below
 * @property int $low_below
 */
class StockThreshold extends Model
{
    protected $fillable = ['component_type_id', 'abo', 'critical_below', 'low_below'];

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function componentType(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'component_type_id');
    }
}
