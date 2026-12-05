<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Kegiatan UDD (donor darah/mobil unit, edukasi, sosialisasi, kerja sama)
 * beserta dokumentasi galeri dan workflow persetujuan publikasi.
 *
 * @property int $id
 * @property string $code
 * @property string $title
 * @property string $slug
 * @property bool $is_donor_schedule
 * @property bool $show_on_landing
 * @property string $status draft|in_review|published|archived
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property Carbon|null $published_at
 */
class Activity extends Model
{
    protected $fillable = [
        'code', 'title', 'slug', 'category_id', 'target_period_id', 'target_id',
        'responsible_employee_id', 'responsible_name', 'activity_type', 'is_donor_schedule',
        'starts_at', 'ends_at', 'location_name', 'address',
        'target_participants', 'actual_participants', 'target_bags', 'actual_bags',
        'plan_summary', 'description', 'result_summary', 'evaluation_notes',
        'status', 'show_on_landing', 'published_at', 'archived_at', 'created_by', 'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_donor_schedule' => 'boolean',
            'show_on_landing' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'published_at' => 'datetime',
            'archived_at' => 'datetime',
            'target_participants' => 'integer',
            'actual_participants' => 'integer',
            'target_bags' => 'integer',
            'actual_bags' => 'integer',
        ];
    }

    public function responsibleLabel(): string
    {
        return $this->responsibleEmployee?->name ?? $this->responsible_name ?? '—';
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'category_id')->withTrashed();
    }

    /**
     * @return BelongsTo<TargetPeriod, $this>
     */
    public function targetPeriod(): BelongsTo
    {
        return $this->belongsTo(TargetPeriod::class, 'target_period_id');
    }

    /**
     * @return BelongsTo<Target, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class, 'target_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function responsibleEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'responsible_employee_id')->withTrashed();
    }

    /**
     * @return HasMany<ActivityMedia, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(ActivityMedia::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ActivityApproval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(ActivityApproval::class)->orderByDesc('acted_at')->orderByDesc('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
