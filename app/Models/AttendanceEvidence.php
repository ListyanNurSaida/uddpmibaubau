<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Foto bukti absensi, disimpan di disk privat.
 *
 * @property int $id
 * @property string $type check_in|check_out
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 */
class AttendanceEvidence extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'attendance_evidences';

    /**
     * @var list<string>
     */
    protected $fillable = ['attendance_id', 'type', 'disk', 'path', 'mime_type', 'size_bytes', 'sha256'];

    /**
     * @return BelongsTo<Attendance, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
