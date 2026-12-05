<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $logistic_document_id
 * @property int $logistic_item_id
 * @property int|null $source_line_id
 * @property string $quantity
 * @property string|null $approved_quantity
 * @property string|null $accepted_quantity
 * @property string|null $rejected_quantity
 * @property string|null $system_quantity
 * @property string|null $unit_price
 * @property string|null $tax_percent
 * @property string $batch_no
 * @property Carbon|null $expiry_date
 * @property string $serial_no
 */
class LogisticDocumentLine extends Model
{
    protected $fillable = [
        'logistic_document_id', 'logistic_item_id', 'source_line_id', 'quantity', 'approved_quantity', 'accepted_quantity', 'rejected_quantity',
        'system_quantity', 'reject_reason', 'unit_price', 'tax_percent', 'batch_no', 'expiry_date', 'serial_no', 'condition', 'note',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'approved_quantity' => 'decimal:3',
            'accepted_quantity' => 'decimal:3',
            'rejected_quantity' => 'decimal:3',
            'system_quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'expiry_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        $guard = function (LogisticDocumentLine $line): void {
            $status = LogisticDocument::query()->whereKey($line->logistic_document_id)->value('status');

            if (in_array($status, ['posted', 'received', 'reversed', 'completed', 'cancelled', 'rejected'], true)) {
                throw new LogicException('Baris dokumen yang sudah final tidak dapat diubah.');
            }
        };

        static::updating($guard);
        static::deleting($guard);
    }

    /**
     * @return BelongsTo<LogisticDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LogisticDocument::class, 'logistic_document_id');
    }

    /**
     * @return BelongsTo<LogisticItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(LogisticItem::class, 'logistic_item_id');
    }

    /**
     * @return BelongsTo<LogisticDocumentLine, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(LogisticDocumentLine::class, 'source_line_id');
    }

    /**
     * @return HasMany<LogisticDocumentLine, $this>
     */
    public function derived(): HasMany
    {
        return $this->hasMany(LogisticDocumentLine::class, 'source_line_id');
    }

    public function lineTotal(): float
    {
        $quantity = (float) $this->quantity;
        $price = (float) ($this->unit_price ?? 0);
        $tax = (float) ($this->tax_percent ?? 0);

        return round($quantity * $price * (1 + $tax / 100), 2);
    }
}
