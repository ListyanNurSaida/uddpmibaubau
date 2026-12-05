<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Catatan hasil uji restore maupun pemulihan database beserta durasi pemulihan.
 *
 * @property int $id
 * @property int $backup_id
 * @property string $environment
 * @property string $target_label
 * @property string $status
 * @property int $duration_ms
 * @property bool $checksum_verified
 * @property int $tables_restored
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 */
class RestoreLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'backup_id',
        'environment',
        'target_label',
        'status',
        'duration_ms',
        'checksum_verified',
        'tables_restored',
        'approval_reference',
        'notes',
        'initiated_by',
        'approved_by',
        'started_at',
        'completed_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'duration_ms' => 'integer',
            'checksum_verified' => 'boolean',
            'tables_restored' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<BackupRecord, $this>
     */
    public function backup(): BelongsTo
    {
        return $this->belongsTo(BackupRecord::class, 'backup_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
