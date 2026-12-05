<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Riwayat backup database MySQL & arsip media/dokumen.
 *
 * @property int $id
 * @property string $filename
 * @property string $kind
 * @property string $format
 * @property string $trigger_type
 * @property string $retention_tier
 * @property string $disk
 * @property string $path
 * @property string|null $offsite_disk
 * @property string|null $offsite_path
 * @property bool $is_encrypted
 * @property int $size_bytes
 * @property string|null $checksum_sha256
 * @property string $status
 * @property Carbon|null $expires_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 */
class BackupRecord extends Model
{
    protected $table = 'backups';

    protected $fillable = [
        'filename',
        'kind',
        'format',
        'trigger_type',
        'retention_tier',
        'disk',
        'path',
        'offsite_disk',
        'offsite_path',
        'is_encrypted',
        'encryption_cipher',
        'size_bytes',
        'checksum_sha256',
        'includes_schema',
        'includes_data',
        'includes_indexes',
        'includes_foreign_keys',
        'includes_triggers',
        'includes_routines',
        'status',
        'error_message',
        'notes',
        'expires_at',
        'created_by',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
            'size_bytes' => 'integer',
            'includes_schema' => 'boolean',
            'includes_data' => 'boolean',
            'includes_indexes' => 'boolean',
            'includes_foreign_keys' => 'boolean',
            'includes_triggers' => 'boolean',
            'includes_routines' => 'boolean',
            'expires_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<RestoreLog, $this>
     */
    public function restores(): HasMany
    {
        return $this->hasMany(RestoreLog::class, 'backup_id');
    }
}
