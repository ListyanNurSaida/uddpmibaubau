<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Surat masuk. Nomor agenda internal terpisah dari nomor asli pengirim.
 *
 * @property int $id
 * @property string $agenda_number
 * @property Carbon $received_at
 * @property string|null $original_number
 * @property string $sender
 * @property string $subject
 * @property int|null $category_id
 * @property string $confidentiality
 * @property string $status
 * @property int|null $received_by
 */
class IncomingLetter extends Model
{
    protected $fillable = [
        'received_at', 'original_number', 'original_date', 'sender', 'subject', 'category_id', 'urgency', 'confidentiality', 'channel', 'summary',
    ];

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'original_date' => 'date', 'closed_at' => 'datetime'];
    }

    public function isConfidential(): bool
    {
        return $this->confidentiality !== 'normal' || ($this->category?->attributes['restricted'] ?? 'no') === 'yes';
    }

    /**
     * Surat yang boleh dilihat pengguna: semua (permission view) kecuali rahasia/terbatas,
     * ditambah surat yang didisposisikan kepadanya atau yang ia registrasi.
     *
     * @param  Builder<IncomingLetter>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $canView = $user->can('incoming-letters.view');
        $canConfidential = $user->can('confidential-letters.view');

        if ($canView && $canConfidential) {
            return;
        }

        $query->where(function (Builder $outer) use ($user, $canView): void {
            $outer->where('received_by', $user->id)
                ->orWhereHas('dispositions', fn (Builder $d) => $d->where('to_user_id', $user->id));

            if ($canView) {
                $outer->orWhere(fn (Builder $visible) => $visible->where('confidentiality', 'normal')
                    ->whereDoesntHave('category', fn (Builder $c) => $c->where('attributes->restricted', 'yes')));
            }
        });
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'category_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return HasMany<LetterDisposition, $this>
     */
    public function dispositions(): HasMany
    {
        return $this->hasMany(LetterDisposition::class)->orderBy('id');
    }

    /**
     * @return MorphMany<LetterFile, $this>
     */
    public function files(): MorphMany
    {
        return $this->morphMany(LetterFile::class, 'letter')->orderBy('id');
    }

    /**
     * @return MorphMany<LetterEvent, $this>
     */
    public function events(): MorphMany
    {
        return $this->morphMany(LetterEvent::class, 'letter')->orderBy('id');
    }
}
