<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Periode target mingguan atau bulanan mengikuti awal minggu & zona waktu UDD.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $period_type weekly|monthly
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property int $week_starts_on
 * @property string $status open|closed
 */
class TargetPeriod extends Model
{
    protected $fillable = [
        'code', 'name', 'period_type', 'starts_on', 'ends_on', 'week_starts_on', 'status', 'notes', 'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'week_starts_on' => 'integer',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * @return HasMany<Target, $this>
     */
    public function targets(): HasMany
    {
        return $this->hasMany(Target::class);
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
}
