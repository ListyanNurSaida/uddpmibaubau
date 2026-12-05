<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot versi desain Studio Publikasi.
 *
 * @property int $id
 * @property int $publication_id
 * @property int $version
 * @property array<string, mixed> $design_data
 */
class PublicationVersion extends Model
{
    protected $fillable = [
        'publication_id', 'version', 'title', 'preset_key', 'width_px', 'height_px', 'design_data', 'change_note', 'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'width_px' => 'integer',
            'height_px' => 'integer',
            'design_data' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Publication, $this>
     */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
