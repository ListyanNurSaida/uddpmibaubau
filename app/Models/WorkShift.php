<?php

namespace App\Models;

use Database\Factories\WorkShiftFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property string $start_time HH:MM:SS
 * @property string $end_time HH:MM:SS
 * @property int $late_tolerance_minutes
 * @property bool $is_active
 */
class WorkShift extends Model
{
    /** @use HasFactory<WorkShiftFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'start_time', 'end_time', 'late_tolerance_minutes', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'late_tolerance_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Shift malam: jam pulang lebih awal dari jam masuk (melewati tengah malam).
     */
    public function crossesMidnight(): bool
    {
        return $this->end_time <= $this->start_time;
    }
}
