<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Dokumentasi foto kegiatan. Disimpan di disk privat dan hanya dapat diakses
 * publik bila kegiatan terbit dan persetujuan publikasi foto dicentang.
 *
 * @property int $id
 * @property int $activity_id
 * @property string $path
 * @property int $sort_order
 * @property bool $is_cover
 * @property bool $publication_approved
 * @property Carbon|null $consent_at
 */
class ActivityMedia extends Model
{
    protected $table = 'activity_media';

    protected $fillable = [
        'activity_id', 'path', 'original_name', 'mime', 'size', 'caption', 'description',
        'sort_order', 'is_cover', 'publication_approved', 'consent_note', 'consent_by', 'consent_at', 'uploaded_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'size' => 'integer',
            'is_cover' => 'boolean',
            'publication_approved' => 'boolean',
            'consent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Activity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function consentUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consent_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
