<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Timeline permintaan (append-only).
 */
class BloodRequestEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['blood_request_id', 'allocation_id', 'event', 'from_status', 'to_status', 'note', 'user_id', 'actor_label'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Timeline permintaan tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Timeline permintaan tidak dapat dihapus.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<BloodRequestAllocation, $this>
     */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(BloodRequestAllocation::class);
    }
}
