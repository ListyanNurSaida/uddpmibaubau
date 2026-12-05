<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Timeline surat (append-only).
 */
class LetterEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['letter_type', 'letter_id', 'event', 'note', 'user_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat surat tidak dapat diubah.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
