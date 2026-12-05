<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Target indikator donor, distribusi/pelayanan, kegiatan, atau mutu per periode.
 *
 * @property int $id
 * @property int $target_period_id
 * @property string $metric_key
 * @property string $title
 * @property string $unit
 * @property string $comparison_mode at_least|at_most
 * @property float $target_value
 * @property int $version
 * @property string $status draft|pending_approval|approved|rejected
 * @property float|null $manual_actual_value
 * @property Carbon|null $approved_at
 */
class Target extends Model
{
    protected $fillable = [
        'target_period_id', 'metric_key', 'title', 'unit', 'comparison_mode', 'target_value',
        'scope_blood_group', 'scope_rhesus', 'scope_location', 'scope_work_unit_id', 'scope_category_id',
        'version', 'status', 'manual_actual_value', 'definition_note', 'approval_note',
        'approved_by', 'approved_at', 'created_by', 'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_value' => 'float',
            'manual_actual_value' => 'float',
            'version' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function canEditDirectly(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function scopeLabel(): string
    {
        $parts = [];

        if ($this->scope_blood_group) {
            $rh = $this->scope_rhesus === 'POS' ? '+' : ($this->scope_rhesus === 'NEG' ? '−' : '');
            $parts[] = 'Gol. '.$this->scope_blood_group.$rh;
        }

        if ($this->scope_location) {
            $parts[] = $this->scope_location;
        }

        if ($this->scopeWorkUnit) {
            $parts[] = $this->scopeWorkUnit->name;
        }

        if ($this->scopeCategory) {
            $parts[] = $this->scopeCategory->name;
        }

        return implode(' · ', $parts);
    }

    /**
     * @return BelongsTo<TargetPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(TargetPeriod::class, 'target_period_id');
    }

    /**
     * @return BelongsTo<WorkUnit, $this>
     */
    public function scopeWorkUnit(): BelongsTo
    {
        return $this->belongsTo(WorkUnit::class, 'scope_work_unit_id');
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function scopeCategory(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'scope_category_id')->withTrashed();
    }

    /**
     * @return HasMany<TargetRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(TargetRevision::class)->orderByDesc('version');
    }

    /**
     * @return HasMany<Activity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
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
