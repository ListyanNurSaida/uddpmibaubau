<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Keputusan peninjauan surat keluar (append-only).
 */
class OutgoingLetterReview extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['outgoing_letter_id', 'reviewer_id', 'decision', 'note', 'version'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat surat tidak dapat diubah.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
