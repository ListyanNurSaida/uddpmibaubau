<?php

namespace App\Services\Attendance;

use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\WorkLocation;
use App\Support\Geo;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Memverifikasi lokasi dan/atau foto sesuai mode absensi yang aktif.
 * Seluruh pengecekan dilakukan di server; data dari perangkat hanya input.
 */
class AttendanceVerifier
{
    /**
     * @param  array{latitude?: float|string|null, longitude?: float|string|null, accuracy?: float|string|null}  $position
     * @return array{location_id: int|null, distance_m: int|null, latitude: float|null, longitude: float|null, accuracy_m: int|null, photo: UploadedFile|null}
     *
     * @throws ValidationException
     */
    public function verify(AttendanceSetting $setting, Employee $employee, array $position, ?UploadedFile $photo): array
    {
        $mode = $setting->verification_mode;
        $result = ['location_id' => null, 'distance_m' => null, 'latitude' => null, 'longitude' => null, 'accuracy_m' => null, 'photo' => null];

        if ($mode->requiresLocation()) {
            $result = [...$result, ...$this->verifyLocation($setting, $employee, $position)];
        }

        if ($mode->requiresPhoto()) {
            if ($photo === null) {
                throw ValidationException::withMessages(['photo' => 'Foto wajib diambil langsung dari kamera.']);
            }

            $result['photo'] = $photo;
        }

        return $result;
    }

    /**
     * @param  array{latitude?: float|string|null, longitude?: float|string|null, accuracy?: float|string|null}  $position
     * @return array{location_id: int, distance_m: int, latitude: float, longitude: float, accuracy_m: int}
     *
     * @throws ValidationException
     */
    protected function verifyLocation(AttendanceSetting $setting, Employee $employee, array $position): array
    {
        if (! is_numeric($position['latitude'] ?? null) || ! is_numeric($position['longitude'] ?? null)) {
            throw ValidationException::withMessages([
                'location' => 'Lokasi tidak tersedia. Aktifkan GPS dan izinkan akses lokasi pada browser, lalu coba lagi.',
            ]);
        }

        $latitude = (float) $position['latitude'];
        $longitude = (float) $position['longitude'];
        $accuracy = is_numeric($position['accuracy'] ?? null) ? (int) ceil((float) $position['accuracy']) : null;

        if ($accuracy === null || $accuracy > $setting->max_gps_accuracy_m) {
            throw ValidationException::withMessages([
                'location' => "Akurasi GPS terlalu rendah (±{$accuracy} m; maksimal {$setting->max_gps_accuracy_m} m). Pindah ke area terbuka lalu coba lagi.",
            ]);
        }

        $locations = $employee->work_location_id
            ? WorkLocation::query()->active()->whereKey($employee->work_location_id)->get()
            : WorkLocation::query()->active()->get();

        if ($locations->isEmpty()) {
            throw ValidationException::withMessages([
                'location' => 'Lokasi kerja belum diatur. Hubungi administrator absensi.',
            ]);
        }

        $nearest = $locations
            ->map(fn (WorkLocation $location) => [
                'location' => $location,
                'distance' => Geo::distanceMeters($latitude, $longitude, $location->latitude, $location->longitude),
            ])
            ->sortBy('distance')
            ->first();

        if ($nearest['distance'] > $nearest['location']->radius_m) {
            throw ValidationException::withMessages([
                'location' => sprintf(
                    'Anda berada ±%s m dari %s (radius %s m). Absen hanya dapat dilakukan di lokasi kerja.',
                    number_format($nearest['distance'], 0, ',', '.'),
                    $nearest['location']->name,
                    number_format($nearest['location']->radius_m, 0, ',', '.'),
                ),
            ]);
        }

        return [
            'location_id' => $nearest['location']->id,
            'distance_m' => (int) round($nearest['distance']),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy_m' => $accuracy,
        ];
    }
}
