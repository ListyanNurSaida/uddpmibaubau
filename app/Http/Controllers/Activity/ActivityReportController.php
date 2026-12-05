<?php

namespace App\Http\Controllers\Activity;

use App\Http\Controllers\Controller;
use App\Models\ReferenceItem;
use App\Models\TargetPeriod;
use App\Services\Activity\ActivityReportService;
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

class ActivityReportController extends Controller
{
    public function index(Request $request, ActivityReportService $service): Response
    {
        Gate::authorize('activities.view');

        $filters = $this->filters($request);

        return Inertia::render('activities/report', [
            'report' => $service->build($filters),
            'filters' => $filters,
            'options' => [
                'statuses' => config('targets.activity_statuses'),
                'categories' => ReferenceItem::query()->ofType('activity-categories')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
                'periods' => TargetPeriod::query()->orderByDesc('starts_on')->get(['id', 'name']),
            ],
            'can' => [
                'export' => $request->user()->can('activities.export'),
                'print' => $request->user()->can('activities.print'),
            ],
        ]);
    }

    public function export(Request $request, ActivityReportService $service, AuditLogger $auditLogger, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('activities.export');

        $filters = $this->filters($request);
        $data = $service->build($filters);
        $format = $exporter->resolveFormat($request, 'csv');
        $auditLogger->log('activities.report_exported', metadata: $data['period'] + ['format' => $format, 'total' => $data['summary']['total_activities']]);

        if ($format !== 'csv') {
            return $exporter->stream(
                format: $format,
                filenameBase: "laporan-kegiatan-{$data['period']['from']}-{$data['period']['to']}",
                title: 'Laporan Kegiatan & Realisasi',
                headers: ['Kode', 'Judul', 'Kategori', 'Tanggal', 'Lokasi', 'Penanggung Jawab', 'Target Peserta', 'Realisasi Peserta', 'Target Kantong', 'Realisasi Kantong', 'Status'],
                rows: collect($data['rows'])->map(fn ($row) => [
                    $row['code'],
                    $row['title'],
                    $row['category'],
                    Format::date(Carbon::parse($row['starts_at'])),
                    $row['location_name'],
                    $row['responsible'],
                    $row['target_participants'],
                    $row['actual_participants'],
                    $row['target_bags'],
                    $row['actual_bags'],
                    $row['status_label'],
                ]),
                infoLines: ["Periode: {$data['period']['from']} s.d. {$data['period']['to']}"],
            );
        }

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Laporan Kegiatan & Realisasi', $data['period']['from'].' s.d. '.$data['period']['to']], ';');
            fputcsv($handle, [], ';');
            fputcsv($handle, ['Ringkasan', 'Nilai'], ';');
            fputcsv($handle, ['Total kegiatan', $data['summary']['total_activities']], ';');
            fputcsv($handle, ['Kegiatan terbit/arsip', $data['summary']['published_activities']], ';');
            fputcsv($handle, ['Target peserta', $data['summary']['target_participants']], ';');
            fputcsv($handle, ['Realisasi peserta', $data['summary']['actual_participants']], ';');
            fputcsv($handle, ['Target kantong', $data['summary']['target_bags']], ';');
            fputcsv($handle, ['Realisasi kantong', $data['summary']['actual_bags']], ';');
            fputcsv($handle, [], ';');
            fputcsv($handle, ['Kategori', 'Jumlah', 'Terbit/Arsip', 'Target Peserta', 'Realisasi Peserta', 'Target Kantong', 'Realisasi Kantong'], ';');

            foreach ($data['byCategory'] as $row) {
                fputcsv($handle, [$row['label'], $row['total'], $row['published'], $row['target_participants'], $row['actual_participants'], $row['target_bags'], $row['actual_bags']], ';');
            }

            fputcsv($handle, [], ';');
            fputcsv($handle, ['Kode', 'Judul', 'Kategori', 'Tanggal', 'Lokasi', 'Penanggung Jawab', 'Target Peserta', 'Realisasi Peserta', 'Target Kantong', 'Realisasi Kantong', 'Status'], ';');

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['code'],
                    $row['title'],
                    $row['category'],
                    Format::date(Carbon::parse($row['starts_at'])),
                    $row['location_name'],
                    $row['responsible'],
                    $row['target_participants'],
                    $row['actual_participants'],
                    $row['target_bags'],
                    $row['actual_bags'],
                    $row['status_label'],
                ], ';');
            }

            fclose($handle);
        }, "laporan-kegiatan-{$data['period']['from']}-{$data['period']['to']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function filters(Request $request): array
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return [
            'from' => $request->string('from')->toString() ?: today()->startOfMonth()->toDateString(),
            'to' => $request->string('to')->toString() ?: today()->toDateString(),
            'category_id' => $request->integer('category_id') ?: null,
            'status' => $request->string('status')->toString() ?: null,
            'target_period_id' => $request->integer('target_period_id') ?: null,
        ];
    }
}
