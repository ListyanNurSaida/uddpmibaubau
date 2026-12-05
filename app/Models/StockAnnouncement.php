<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Pengumuman kebutuhan stok darah profesional untuk publik & Studio Publikasi.
 *
 * @property int $id
 * @property string $code
 * @property string $title
 * @property list<string> $blood_groups
 * @property list<int>|null $component_type_ids
 * @property int|null $target_bags
 * @property string $message
 * @property string $voluntary_call
 * @property string $location
 * @property bool $include_schedules
 * @property list<int>|null $schedule_ids
 * @property string|null $official_contact_label
 * @property string|null $official_contact_phone
 * @property string|null $official_contact_whatsapp
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $status
 * @property bool $auto_deactivate_when_fulfilled
 * @property Carbon|null $needs_review_at
 * @property Carbon|null $fulfilled_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $archived_at
 */
class StockAnnouncement extends Model
{
    protected $fillable = [
        'code',
        'title',
        'blood_groups',
        'component_type_ids',
        'target_bags',
        'message',
        'voluntary_call',
        'location',
        'include_schedules',
        'schedule_ids',
        'official_contact_label',
        'official_contact_phone',
        'official_contact_whatsapp',
        'starts_at',
        'ends_at',
        'auto_deactivate_when_fulfilled',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'blood_groups' => 'array',
            'component_type_ids' => 'array',
            'target_bags' => 'integer',
            'include_schedules' => 'boolean',
            'schedule_ids' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'auto_deactivate_when_fulfilled' => 'boolean',
            'needs_review_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function canEdit(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }

    public function isCurrentlyPublished(): bool
    {
        return $this->status === 'approved'
            && $this->starts_at !== null
            && $this->ends_at !== null
            && $this->starts_at->lte(now())
            && $this->ends_at->gte(now());
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublishedWindow(Builder $query): Builder
    {
        return $query
            ->where('status', 'approved')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now());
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
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /**
     * @return HasMany<StockAnnouncementEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(StockAnnouncementEvent::class, 'stock_announcement_id');
    }
}
