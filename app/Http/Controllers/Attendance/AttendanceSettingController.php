<?php

namespace App\Http\Controllers\Attendance;

use App\Enums\AttendanceVerificationMode;
use App\Http\Controllers\Controller;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\WorkLocation;
use App\Models\WorkShift;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaturan absensi: mode verifikasi, lokasi & radius, shift & toleransi, hari kerja/libur.
 */
class AttendanceSettingController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request): Response
    {
        Gate::authorize('attendance-settings.view');

        $setting = AttendanceSetting::current();

        return Inertia::render('attendance/settings', [
            'setting' => [
                'verification_mode' => $setting->verification_mode->value,
                'max_gps_accuracy_m' => $setting->max_gps_accuracy_m,
                'working_days' => $setting->working_days,
                'max_photo_kb' => $setting->max_photo_kb,
            ],
            'modes' => collect(AttendanceVerificationMode::cases())->map(fn (AttendanceVerificationMode $mode) => ['value' => $mode->value, 'label' => $mode->label()]),
            'locations' => WorkLocation::query()->withCount(['employees' => fn ($query) => $query->where('is_active', true)])->orderBy('name')->get(),
            'shifts' => WorkShift::query()->orderBy('start_time')->get()->map(fn (WorkShift $shift) => [
                ...$shift->only(['id', 'name', 'late_tolerance_minutes', 'is_active']),
                'start_time' => substr($shift->start_time, 0, 5),
                'end_time' => substr($shift->end_time, 0, 5),
                'crosses_midnight' => $shift->crossesMidnight(),
            ]),
            'holidays' => Holiday::query()->whereYear('date', '>=', now()->year)->orderBy('date')->get(['id', 'date', 'name'])
                ->map(fn (Holiday $holiday) => ['id' => $holiday->id, 'date' => $holiday->date->toDateString(), 'name' => $holiday->name]),
            'can' => ['update' => $request->user()->can('attendance-settings.update')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('attendance-settings.update');

        $validated = $request->validate([
            'verification_mode' => ['required', Rule::enum(AttendanceVerificationMode::class)],
            'max_gps_accuracy_m' => ['required', 'integer', 'min:5', 'max:1000'],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'between:1,7', 'distinct'],
            'max_photo_kb' => ['required', 'integer', 'min:100', 'max:10240'],
        ], attributes: [
            'verification_mode' => 'mode verifikasi', 'max_gps_accuracy_m' => 'batas akurasi GPS', 'working_days' => 'hari kerja', 'max_photo_kb' => 'ukuran foto maksimal',
        ]);

        $setting = AttendanceSetting::current();
        $before = $setting->only(array_keys($validated));
        $validated['working_days'] = collect($validated['working_days'])->map(fn ($day) => (int) $day)->sort()->values()->all();
        $setting->update($validated);

        $this->auditLogger->log('attendance_settings.updated', $setting, $before, $setting->fresh()->only(array_keys($validated)));

        return back()->with('success', 'Pengaturan absensi disimpan.');
    }

    public function storeLocation(Request $request): RedirectResponse
    {
        Gate::authorize('attendance-settings.update');
        $location = WorkLocation::query()->create($this->validateLocation($request));
        $this->auditLogger->log('work_locations.created', $location, newValues: $location->only(['name', 'latitude', 'longitude', 'radius_m']));

        return back()->with('success', 'Lokasi kerja ditambahkan.');
    }

    public function updateLocation(Request $request, WorkLocation $location): RedirectResponse
    {
        Gate::authorize('attendance-settings.update');
        $location->update($this->validateLocation($request, $location));

        if ($location->wasChanged()) {
            $this->auditLogger->logModelChange('work_locations.updated', $location);
        }

        return back()->with('success', 'Lokasi kerja diperbarui.');
    }

    public function destroyLocation(WorkLocation $location): RedirectResponse
    {
        Gate::authorize('attendance-settings.update');

        if (Employee::query()->where('work_location_id', $location->id)->exists()) {
            return back()->with('error', 'Lokasi masih ditetapkan untuk pegawai. Nonaktifkan saja bila tidak dipakai.');
        }

        $location->delete();
        $this->auditLogger->log('work_locations.deleted', $location, oldValues: $location->only(['name']));

        return back()->with('success', 'Lokasi kerja dihapus.');
    }

    public function storeShift(Request $request): RedirectResponse
    {
        Gate::authorize('attendance-settings.update');
        $shift = WorkShift::query()->create($this->validateShift($request));
        $this->auditLogger->log('work_shifts.created', $shift, newValues: $shift->only(['name', 'start_time', 'end_time', 'late_tolerance_minutes']));

        return back()->with('success', 'Shift ditambahkan.');
    }

    public function updateShift(Request $request, WorkShift $shift): RedirectResponse
    {
        Gate::authorize('attendance-settings.update');
        $shift->update($this->validateShift($request, $shift));

        if ($shift->wasChanged()) {
            $this->auditLogger->logModelChange('work_shifts.updated', $shift);
        }

        return back()->with('success', 'Shift diperbarui.');
    }

    public function destroyShift(WorkShift $shift): RedirectResponse
    {
        Gate::authorize('attendance-settings.update');

        if (Employee::query()->where('work_shift_id', $shift->id)->exists()) {
            return back()->with('error', 'Shift masih ditetapkan untuk pegawai. Nonaktifkan saja bila tidak dipakai.');
        }

        $shift->delete();
        $this->auditLogger->log('work_shifts.deleted', $shift, oldValues: $shift->only(['name']));

        return back()->with('success', 'Shift dihapus.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        Gate::authorize('attendance-settings.update');

        $validated = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'date')],
            'name' => ['required', 'string', 'max:150'],
        ], attributes: ['date' => 'tanggal', 'name' => 'keterangan']);

        $holiday = Holiday::query()->create($validated);
        $this->auditLogger->log('holidays.created', $holiday, newValues: $validated);

        return back()->with('success', 'Hari libur ditambahkan.');
    }

    public function destroyHoliday(Holiday $holiday): RedirectResponse
    {
        Gate::authorize('attendance-settings.update');

        $this->auditLogger->log('holidays.deleted', $holiday, oldValues: ['date' => $holiday->date->toDateString(), 'name' => $holiday->name]);
        $holiday->delete();

        return back()->with('success', 'Hari libur dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateLocation(Request $request, ?WorkLocation $location = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('work_locations')->ignore($location)],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'min:10', 'max:5000'],
            'is_active' => ['boolean'],
        ], attributes: ['name' => 'nama lokasi', 'latitude' => 'lintang', 'longitude' => 'bujur', 'radius_m' => 'radius']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateShift(Request $request, ?WorkShift $shift = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('work_shifts')->ignore($shift)],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'is_active' => ['boolean'],
        ], attributes: ['name' => 'nama shift', 'start_time' => 'jam masuk', 'end_time' => 'jam pulang', 'late_tolerance_minutes' => 'toleransi terlambat']);
    }
}
