<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Antrean dan riwayat ekspor laporan ukuran besar.
 *
 * @property int $id
 * @property int $user_id
 * @property string $module
 * @property string $title
 * @property string $format xlsx|pdf|csv
 * @property string $status pending|processing|completed|failed
 * @property string|null $file_path
 * @property string|null $filename
 * @property int $row_count
 * @property array<string, mixed>|null $filters
 * @property Carbon|null $completed_at
 * @property Carbon|null $expires_at
 */
class ReportExport extends Model
{
    protected $fillable = [
        'user_id', 'module', 'title', 'format', 'status', 'file_path', 'filename',
        'row_count', 'filters', 'error_message', 'completed_at', 'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'row_count' => 'integer',
            'filters' => 'array',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
