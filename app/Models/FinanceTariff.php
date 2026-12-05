<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tarif penggantian BPPD per jenis komponen darah yang ditetapkan UDD.
 *
 * @property int $id
 * @property int $component_type_id
 * @property int $amount
 * @property Carbon $effective_from
 * @property bool $is_active
 */
class FinanceTariff extends Model
{
    protected $fillable = [
        'component_type_id',
        'amount',
        'effective_from',
        'legal_basis',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'effective_from' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function componentType(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'component_type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
