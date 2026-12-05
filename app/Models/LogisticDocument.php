<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Dokumen logistik bertipe (lihat config('logistics.types')).
 *
 * Dokumen yang sudah memengaruhi stok tidak dapat dihapus; pembatalan
 * dilakukan dengan reversal yang tercatat di kartu stok.
 *
 * @property int $id
 * @property string $type
 * @property string $number
 * @property string $status
 * @property Carbon $document_date
 * @property int|null $warehouse_id
 * @property int|null $target_warehouse_id
 * @property int|null $vendor_id
 * @property int|null $work_unit_id
 * @property int|null $parent_id
 * @property int|null $requester_id
 * @property int|null $created_by
 * @property bool $emergency
 * @property string|null $reason_type
 * @property Carbon|null $approved_at
 * @property Carbon|null $posted_at
 * @property Carbon|null $received_at
 */
class LogisticDocument extends Model
{
    /** Status yang berarti stok sudah berubah. */
    public const STOCK_STATUSES = ['posted', 'issued', 'received'];

    protected $fillable = [
        'type', 'number', 'status', 'document_date', 'warehouse_id', 'target_warehouse_id', 'vendor_id', 'work_unit_id', 'parent_id',
        'requester_id', 'reference_number', 'invoice_number', 'purpose', 'reason_type', 'receipt_result', 'emergency', 'needed_by',
        'expected_at', 'notes', 'total_amount', 'created_by', 'approved_at', 'approved_by', 'approval_note', 'posted_at', 'posted_by',
        'received_at', 'received_by', 'recipient_name', 'cancelled_at', 'cancelled_by', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'needed_by' => 'date',
            'expected_at' => 'date',
            'emergency' => 'boolean',
            'total_amount' => 'decimal:2',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (LogisticDocument $document): void {
            if ($document->movements()->exists()) {
                throw new LogicException('Dokumen yang sudah diposting tidak dapat dihapus. Gunakan reversal.');
            }
        });
    }

    /**
     * @return array{label: string, short: string, view: string, create: string|null, stock: string|null}
     */
    public function definition(): array
    {
        return config('logistics.types')[$this->type];
    }

    public function statusLabel(): string
    {
        return config("logistics.statuses.{$this->status}", $this->status);
    }

    /**
     * Pengguna dapat melihat semua dokumen tipe ini, atau hanya miliknya.
     *
     * @param  Builder<LogisticDocument>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user, ?string $type = null): void
    {
        $types = $type ? [$type] : array_keys(config('logistics.types'));
        $all = array_values(array_filter($types, fn (string $item) => $user->can(config('logistics.types')[$item]['view'])));

        $query->when($type, fn (Builder $q) => $q->where('type', $type))
            ->where(fn (Builder $q) => $q->whereIn('type', $all ?: ['-'])
                ->orWhere('requester_id', $user->id)
                ->orWhere('created_by', $user->id));
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->can($this->definition()['view']) || $this->requester_id === $user->id || $this->created_by === $user->id;
    }

    /**
     * @return HasMany<LogisticDocumentLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(LogisticDocumentLine::class)->orderBy('id');
    }

    /**
     * @return HasMany<LogisticMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(LogisticMovement::class)->orderBy('id');
    }

    /**
     * @return HasMany<LogisticDocumentEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(LogisticDocumentEvent::class)->orderBy('id');
    }

    /**
     * @return MorphMany<LogisticFile, $this>
     */
    public function files(): MorphMany
    {
        return $this->morphMany(LogisticFile::class, 'attachable')->orderBy('id');
    }

    /**
     * @return BelongsTo<LogisticDocument, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(LogisticDocument::class, 'parent_id');
    }

    /**
     * @return HasMany<LogisticDocument, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(LogisticDocument::class, 'parent_id')->orderBy('id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function targetWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'target_warehouse_id');
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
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
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
