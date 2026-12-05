<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Surat keluar. Nomor final diberikan saat disetujui/terbit; isi surat
 * terbit dibekukan (perubahan dibuat sebagai ralat/revisi baru).
 *
 * @property int $id
 * @property string|null $number
 * @property int|null $category_id
 * @property string $subject
 * @property string $recipient
 * @property string $body
 * @property string $confidentiality
 * @property string $status
 * @property int $version
 * @property int|null $parent_id
 * @property Carbon|null $letter_date
 * @property array<string, mixed>|null $final_snapshot
 * @property int|null $created_by
 */
class OutgoingLetter extends Model
{
    /** Kolom isi yang dikunci setelah terbit. */
    public const CONTENT_FIELDS = [
        'category_id', 'subject', 'recipient', 'recipient_address', 'basis', 'body', 'attachment_note', 'carbon_copy', 'confidentiality', 'signatory_id',
    ];

    public const LOCKED_STATUSES = ['issued', 'sent', 'archived', 'cancelled'];

    protected $fillable = [...self::CONTENT_FIELDS, 'parent_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'letter_date' => 'date',
            'final_snapshot' => 'array',
            'submitted_at' => 'datetime',
            'issued_at' => 'datetime',
            'sent_at' => 'datetime',
            'archived_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (OutgoingLetter $letter): void {
            $wasLocked = in_array($letter->getOriginal('status'), self::LOCKED_STATUSES, true);

            if ($wasLocked && ($letter->isDirty(self::CONTENT_FIELDS) || $letter->isDirty(['number', 'final_snapshot', 'content_hash', 'letter_date', 'signature_path', 'signature_size']))) {
                throw new LogicException('Surat yang sudah terbit tidak dapat diubah. Buat ralat/revisi.');
            }
        });

        static::deleting(function (OutgoingLetter $letter): void {
            if ($letter->number !== null) {
                throw new LogicException('Surat bernomor tidak dapat dihapus; batalkan dengan alasan.');
            }
        });
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    public function isConfidential(): bool
    {
        return $this->confidentiality !== 'normal' || ($this->category?->attributes['restricted'] ?? 'no') === 'yes';
    }

    /**
     * @return array<string, mixed>
     */
    public function contentSnapshot(): array
    {
        $this->loadMissing(['category', 'signatory']);

        return [
            ...$this->only(self::CONTENT_FIELDS),
            'category' => $this->category?->name,
            'signatory' => $this->signatory ? ['name' => $this->signatory->name, 'position_title' => $this->signatory->position_title, 'identity_number' => $this->signatory->identity_number] : null,
        ];
    }

    /**
     * @param  Builder<OutgoingLetter>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $canView = $user->can('outgoing-letters.view');
        $canConfidential = $user->can('confidential-letters.view');

        if ($canView && $canConfidential) {
            return;
        }

        $query->where(function (Builder $outer) use ($user, $canView): void {
            $outer->where('created_by', $user->id);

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
     * @return BelongsTo<Signatory, $this>
     */
    public function signatory(): BelongsTo
    {
        return $this->belongsTo(Signatory::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return BelongsTo<OutgoingLetter, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(OutgoingLetter::class, 'parent_id');
    }

    /**
     * @return HasMany<OutgoingLetter, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(OutgoingLetter::class, 'parent_id');
    }

    /**
     * @return HasMany<OutgoingLetterVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(OutgoingLetterVersion::class)->orderBy('version');
    }

    /**
     * @return HasMany<OutgoingLetterReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(OutgoingLetterReview::class)->orderBy('id');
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
