<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Log percobaan pengiriman (append-only).
 */
class RecipientMessageAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['recipient_message_id', 'event', 'driver', 'provider_message_id', 'error', 'user_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Log pengiriman tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Log pengiriman tidak dapat dihapus.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
