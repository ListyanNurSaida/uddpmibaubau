<?php

namespace App\Http\Requests\Attendance;

use App\Models\AttendanceSetting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Data dari perangkat saat absen. Waktu klien sengaja tidak diterima;
 * keabsahan lokasi diperiksa di AttendanceVerifier.
 */
class RecordAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('attendance-self.create');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxPhotoKb = AttendanceSetting::current()->max_photo_kb;

        return [
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'photo' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', "max:{$maxPhotoKb}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['photo' => 'foto', 'latitude' => 'lintang', 'longitude' => 'bujur', 'accuracy' => 'akurasi'];
    }

    /**
     * @return array{latitude: mixed, longitude: mixed, accuracy: mixed}
     */
    public function position(): array
    {
        return [
            'latitude' => $this->validated('latitude'),
            'longitude' => $this->validated('longitude'),
            'accuracy' => $this->validated('accuracy'),
        ];
    }
}
