<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Versi isi surat keluar (append-only).
 */
class OutgoingLetterVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['outgoing_letter_id', 'version', 'snapshot', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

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
