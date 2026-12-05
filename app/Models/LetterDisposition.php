<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Disposisi surat masuk kepada satu pegawai.
 *
 * @property int $id
 * @property int $incoming_letter_id
 * @property int|null $parent_id
 * @property int|null $from_user_id
 * @property int $to_user_id
 * @property string $instruction
 * @property string $priority
 * @property Carbon|null $due_date
 * @property string $status
 */
class LetterDisposition extends Model
{
    protected $fillable = ['incoming_letter_id', 'parent_id', 'from_user_id', 'to_user_id', 'instruction', 'priority', 'due_date'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'read_at' => 'datetime', 'responded_at' => 'datetime', 'last_reminded_at' => 'datetime'];
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'done' && $this->due_date !== null && $this->due_date->lt(today());
    }

    /**
     * @return BelongsTo<IncomingLetter, $this>
     */
    public function letter(): BelongsTo
    {
        return $this->belongsTo(IncomingLetter::class, 'incoming_letter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }
}
