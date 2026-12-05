<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jejak review/persetujuan publikasi dan pengarsipan kegiatan.
 *
 * @property int $id
 * @property int $activity_id
 * @property string $action
 * @property string|null $from_status
 * @property string $to_status
 * @property Carbon $acted_at
 */
class ActivityApproval extends Model
{
    protected $fillable = [
        'activity_id', 'action', 'from_status', 'to_status', 'note', 'acted_by', 'acted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'acted_at' => 'datetime',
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
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }
}
