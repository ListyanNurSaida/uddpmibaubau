<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Riwayat dokumen logistik: append-only.
 */
class LogisticDocumentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['logistic_document_id', 'event', 'note', 'user_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat dokumen tidak dapat diubah.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
