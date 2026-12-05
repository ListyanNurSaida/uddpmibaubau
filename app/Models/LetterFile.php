<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Berkas surat; tidak pernah ditimpa — unggahan baru menjadi baris baru.
 */
class LetterFile extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['letter_type', 'letter_id', 'kind', 'path', 'original_name', 'mime', 'size', 'uploaded_by'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat surat tidak dapat diubah.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
