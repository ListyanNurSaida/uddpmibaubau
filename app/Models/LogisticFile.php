<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Bukti dokumen logistik/aset; unggahan baru selalu menjadi baris baru.
 */
class LogisticFile extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['attachable_type', 'attachable_id', 'kind', 'path', 'original_name', 'mime', 'size', 'uploaded_by'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Berkas bukti tidak dapat diubah.'));
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
