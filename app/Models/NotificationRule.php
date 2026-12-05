<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aturan penerima notifikasi berdasarkan role, unit, dan shift.
 *
 * @property int $id
 * @property string $event
 * @property int|null $role_id
 * @property int|null $work_unit_id
 * @property int|null $work_shift_id
 * @property bool $on_duty_only
 * @property list<string> $channels
 * @property list<string>|null $urgencies
 * @property bool $is_active
 */
class NotificationRule extends Model
{
    protected $fillable = ['event', 'name', 'role_id', 'work_unit_id', 'work_shift_id', 'on_duty_only', 'channels', 'urgencies', 'is_active', 'updated_by'];

    protected function casts(): array
    {
        return ['channels' => 'array', 'urgencies' => 'array', 'on_duty_only' => 'boolean', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return BelongsTo<WorkUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(WorkUnit::class, 'work_unit_id');
    }

    /**
     * @return BelongsTo<WorkShift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class, 'work_shift_id');
    }
}
