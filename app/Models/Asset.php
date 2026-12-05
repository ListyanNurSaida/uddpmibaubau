<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Register aset (inventaris tetap).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $status
 * @property string $condition
 * @property Carbon|null $next_maintenance_at
 * @property Carbon|null $loan_due_at
 */
class Asset extends Model
{
    protected $fillable = [
        'code', 'name', 'logistic_item_id', 'category_id', 'brand', 'model', 'serial_no', 'acquired_at', 'acquisition_cost',
        'source_document_id', 'warehouse_id', 'work_unit_id', 'responsible_user_id', 'condition', 'status', 'borrower',
        'loan_due_at', 'next_maintenance_at', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'acquired_at' => 'date',
            'acquisition_cost' => 'decimal:2',
            'loan_due_at' => 'date',
            'next_maintenance_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<LogisticItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(LogisticItem::class, 'logistic_item_id');
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'category_id')->withTrashed();
    }

    /**
     * @return BelongsTo<LogisticDocument, $this>
     */
    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(LogisticDocument::class, 'source_document_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<WorkUnit, $this>
     */
    public function workUnit(): BelongsTo
    {
        return $this->belongsTo(WorkUnit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /**
     * @return HasMany<AssetEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(AssetEvent::class)->orderByDesc('event_date')->orderByDesc('id');
    }

    /**
     * @return MorphMany<LogisticFile, $this>
     */
    public function files(): MorphMany
    {
        return $this->morphMany(LogisticFile::class, 'attachable')->orderBy('id');
    }
}
