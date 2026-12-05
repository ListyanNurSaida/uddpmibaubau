<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property Carbon $work_date
 * @property AttendanceStatus $status
 * @property int $late_minutes
 * @property Carbon|null $check_in_at
 * @property Carbon|null $check_out_at
 */
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'status' => AttendanceStatus::class,
            'late_minutes' => 'integer',
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
            'check_in_latitude' => 'float',
            'check_in_longitude' => 'float',
            'check_out_latitude' => 'float',
            'check_out_longitude' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<WorkShift, $this>
     */
    public function workShift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class)->withTrashed();
    }

    /**
     * @return HasMany<AttendanceEvidence, $this>
     */
    public function evidences(): HasMany
    {
        return $this->hasMany(AttendanceEvidence::class);
    }

    /**
     * @return BelongsTo<WorkLocation, $this>
     */
    public function checkInLocation(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class, 'check_in_location_id')->withTrashed();
    }

    /**
     * @return BelongsTo<WorkLocation, $this>
     */
    public function checkOutLocation(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class, 'check_out_location_id')->withTrashed();
    }
}
