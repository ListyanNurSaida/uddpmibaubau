<?php

namespace App\Models;

use App\Enums\AttendanceVerificationMode;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan absensi (satu baris).
 *
 * @property AttendanceVerificationMode $verification_mode
 * @property int $max_gps_accuracy_m
 * @property list<int> $working_days ISO-8601: 1 = Senin … 7 = Minggu
 * @property int $max_photo_kb
 */
class AttendanceSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'verification_mode',
        'max_gps_accuracy_m',
        'working_days',
        'max_photo_kb',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'verification_mode' => AttendanceVerificationMode::class,
            'max_gps_accuracy_m' => 'integer',
            'working_days' => 'array',
            'max_photo_kb' => 'integer',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'verification_mode' => AttendanceVerificationMode::LocationPhoto,
            'max_gps_accuracy_m' => 100,
            'working_days' => [1, 2, 3, 4, 5, 6],
            'max_photo_kb' => 2048,
        ]);
    }
}
