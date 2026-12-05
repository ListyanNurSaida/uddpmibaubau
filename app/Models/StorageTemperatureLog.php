<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorageTemperatureLog extends Model
{
    protected $fillable = ['storage_location_id', 'recorded_at', 'temperature', 'out_of_range', 'action_taken', 'recorded_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'temperature' => 'float', 'out_of_range' => 'boolean'];
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'storage_location_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
