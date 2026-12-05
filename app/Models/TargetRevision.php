<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat revisi nilai target beserta alasan perubahan dan catatan persetujuan.
 *
 * @property int $id
 * @property int $target_id
 * @property int $version
 * @property float|null $previous_value
 * @property float $new_value
 * @property string $status pending|approved|rejected
 * @property Carbon|null $approved_at
 */
class TargetRevision extends Model
{
    protected $fillable = [
        'target_id', 'version', 'previous_value', 'new_value', 'change_reason',
        'approval_note', 'status', 'requested_by', 'approved_by', 'approved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'previous_value' => 'float',
            'new_value' => 'float',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Target, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
