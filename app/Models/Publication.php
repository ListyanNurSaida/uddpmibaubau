<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Materi desain Studio Publikasi Media Sosial (Task 14, PRD 13).
 *
 * @property int $id
 * @property string $code
 * @property string $title
 * @property string $category
 * @property string $preset_key
 * @property int $width_px
 * @property int $height_px
 * @property string $aspect_ratio
 * @property bool $is_template
 * @property array<string, mixed> $design_data
 * @property array<string, mixed>|null $stock_snapshot
 * @property int $version
 * @property string $status draft|in_review|approved|rejected|archived
 * @property Carbon|null $approved_at
 */
class Publication extends Model
{
    protected $fillable = [
        'code', 'title', 'category', 'preset_key', 'width_px', 'height_px', 'aspect_ratio',
        'is_template', 'source_publication_id', 'activity_id', 'design_data', 'stock_snapshot',
        'version', 'status', 'approval_note', 'approved_by', 'approved_at', 'created_by', 'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'width_px' => 'integer',
            'height_px' => 'integer',
            'is_template' => 'boolean',
            'design_data' => 'array',
            'stock_snapshot' => 'array',
            'version' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function canEditDirectly(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }

    public function canExportOfficial(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_publication_id');
    }

    /**
     * @return BelongsTo<Activity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /**
     * @return HasMany<PublicationVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(PublicationVersion::class)->orderByDesc('version');
    }

    /**
     * @return HasMany<PublicationAsset, $this>
     */
    public function assets(): HasMany
    {
        return $this->hasMany(PublicationAsset::class)->orderBy('id');
    }

    /**
     * @return HasMany<PublicationApproval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(PublicationApproval::class)->orderByDesc('acted_at')->orderByDesc('id');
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
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
