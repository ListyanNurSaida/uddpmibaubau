<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\WorkUnit;
use App\Services\Attendance\AttendanceRecap;
use App\Services\Audit\AuditLogger;
use App\Services\Reporting\TabularExporter;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dashboard SDM: ringkasan hari ini, rekap bulanan, daftar absensi harian, ekspor.
 */
class AttendanceRecapController extends Controller
{
    public function __construct(protected AttendanceRecap $recap) {}

    public function index(Request $request): Response
    {
        Gate::authorize('attendance.view');

        [$month, $filters] = $this->filters($request);
        $date = $request->date('date') ?? Carbon::today();

        $daily = Attendance::query()
            ->with(['employee:id,name,employee_number', 'workShift:id,name', 'evidences:id,attendance_id,type'])
            ->whereDate('work_date', $date)
            ->when($filters['work_unit_id'] ?? null, fn ($query, $value) => $query->whereHas('employee', fn ($inner) => $inner->where('work_unit_id', $value)))
            ->orderBy('check_in_at')
            ->get()
            ->map(fn (Attendance $attendance) => [...MyAttendanceController::present($attendance), 'employee' => $attendance->employee?->only(['id', 'name', 'employee_number'])]);

        return Inertia::render('attendance/recap', [
            'today' => $this->recap->today(),
            'recap' => $this->recap->monthly($month, $filters),
            'daily' => $daily,
            'filters' => [
                'month' => $month->format('Y-m'),
                'date' => $date->toDateString(),
                'work_unit_id' => $filters['work_unit_id'] ?? '',
                'search' => $filters['search'] ?? '',
            ],
            'workUnits' => WorkUnit::query()->orderBy('name')->get(['id', 'name']),
            'can' => ['export' => $request->user()->can('attendance.export'), 'print' => $request->user()->can('attendance.print')],
        ]);
    }

    /**
     * Ekspor CSV (dapat dibuka Excel) dengan filter yang sama dengan tampilan.
     */
    public function export(Request $request, AuditLogger $auditLogger, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('attendance.export');

        [$month, $filters] = $this->filters($request);
        $recap = $this->recap->monthly($month, $filters);
        $format = $exporter->resolveFormat($request, 'csv');

        $auditLogger->log('attendance.exported', metadata: ['format' => $format, 'month' => $month->format('Y-m'), 'filters' => $filters, 'rows' => count($recap['rows'])]);

        if ($format !== 'csv') {
            return $exporter->stream(
                format: $format,
                filenameBase: 'rekap-absensi-'.$month->format('Y-m'),
                title: 'Rekap Absensi '.config('udd.name'),
                headers: ['No. Pegawai', 'Nama', 'Unit Kerja', 'Hadir', 'Terlambat', 'Menit Terlambat', 'Izin', 'Sakit', 'Cuti', 'Dinas Luar', 'Alpa'],
                rows: collect($recap['rows'])->map(fn ($row) => [
                    $row['employee_number'], $row['name'], $row['work_unit'], $row['present'], $row['late'], $row['late_minutes'],
                    $row['permission'], $row['sick'], $row['annual'], $row['official_duty'], $row['absent'],
                ]),
                infoLines: [$month->locale('id')->translatedFormat('F Y').' · Hari kerja: '.$recap['period']['working_days']],
            );
        }

        $filename = 'rekap-absensi-'.$month->format('Y-m').'.csv';

        return response()->streamDownload(function () use ($recap, $month): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Rekap Absensi '.config('udd.name'), $month->locale('id')->translatedFormat('F Y'), 'Hari kerja: '.$recap['period']['working_days']], ';');
            fputcsv($handle, ['No. Pegawai', 'Nama', 'Unit Kerja', 'Hadir', 'Terlambat', 'Total Menit Terlambat', 'Izin', 'Sakit', 'Cuti', 'Dinas Luar', 'Tanpa Keterangan'], ';');

            foreach ($recap['rows'] as $row) {
                fputcsv($handle, [
                    $row['employee_number'], $row['name'], $row['work_unit'], $row['present'], $row['late'], $row['late_minutes'],
                    $row['permission'], $row['sick'], $row['annual'], $row['official_duty'], $row['absent'],
                ], ';');
            }

            fputcsv($handle, ['Dicetak '.Format::dateTime(now())], ';');
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: Carbon, 1: array{work_unit_id?: string, search?: string}}
     */
    protected function filters(Request $request): array
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? Carbon::createFromFormat('Y-m-d', $request->input('month').'-01')->startOfDay()
            : Carbon::today()->startOfMonth();

        return [$month, array_filter([
            'work_unit_id' => $request->input('work_unit_id') ? (string) (int) $request->input('work_unit_id') : null,
            'search' => $request->filled('search') ? mb_substr((string) $request->input('search'), 0, 100) : null,
        ])];
    }
}
