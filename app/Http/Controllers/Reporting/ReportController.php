<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Controllers\Controller;
use App\Jobs\Reporting\GenerateReportExport;
use App\Models\AuditLog;
use App\Models\Hospital;
use App\Models\ReferenceItem;
use App\Models\ReportExport;
use App\Services\Audit\AuditLogger;
use App\Services\Reporting\ReportingAnalyticsService;
use App\Services\Reporting\TabularExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request, ReportingAnalyticsService $analytics): Response
    {
        Gate::authorize('reports.view');

        $filters = $this->filters($request);
        $user = $request->user();

        $exportableModules = collect(config('reporting.modules', []))
            ->filter(fn (array $mod) => $user->can($mod['permission']))
            ->map(fn (array $mod, string $key) => ['key' => $key, 'label' => $mod['label']])
            ->values();

        $recentExports = ReportExport::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (ReportExport $exp) => [
                'id' => $exp->id,
                'module' => $exp->module,
                'title' => $exp->title,
                'format' => $exp->format,
                'status' => $exp->status,
                'row_count' => $exp->row_count,
                'filename' => $exp->filename,
                'created_at' => $exp->created_at?->toIso8601String(),
                'download_url' => $exp->status === 'completed' ? route('reports.exports.download', $exp) : null,
            ]);

        return Inertia::render('reports/index', [
            'analytics' => $analytics->build($filters, $user),
            'filters' => $filters,
            'options' => [
                'granularities' => ['day' => 'Harian', 'week' => 'Mingguan', 'month' => 'Bulanan'],
                'hospitals' => Hospital::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'blood_groups' => config('stock.abo', ['A', 'B', 'AB', 'O']),
                'activity_categories' => ReferenceItem::query()->ofType('activity-categories')->active()->orderBy('name')->get(['id', 'name']),
                'formats' => config('reporting.formats'),
            ],
            'exportableModules' => $exportableModules,
            'recentExports' => $recentExports,
            'can' => [
                'export' => $user->can('reports.export'),
                'print' => $user->can('reports.print'),
                'auditExport' => $user->can('audit.export'),
            ],
        ]);
    }

    public function exportSummary(
        Request $request,
        ReportingAnalyticsService $analytics,
        TabularExporter $exporter,
        AuditLogger $auditLogger,
    ): HttpResponse|StreamedResponse {
        Gate::authorize('reports.export');

        $filters = $this->filters($request);
        $data = $analytics->build($filters, $request->user());
        $format = $exporter->resolveFormat($request, 'xlsx');

        $rows = [];
        foreach ($data['charts'] as $chart) {
            foreach ($chart['points'] as $point) {
                $val = isset($point['target'])
                    ? "Target {$point['target']} / Realisasi {$point['actual']} ({$point['pct']}%)"
                    : (string) $point['value'];
                $rows[] = [$chart['title'], $point['label'], $val, $chart['period_label'], $chart['definition']];
            }
        }

        $auditLogger->log('reports.summary_exported', metadata: ['format' => $format, 'filters' => $filters, 'rows' => count($rows)]);

        return $exporter->stream(
            format: $format,
            filenameBase: "ringkasan-analitik-{$filters['from']}-{$filters['to']}",
            title: 'Ringkasan Grafik & Analitik UDD',
            headers: ['Grafik / Indikator', 'Kategori / Periode', 'Nilai', 'Rentang', 'Definisi Metrik'],
            rows: $rows,
            infoLines: ['Periode: '.$data['period']['label']],
        );
    }

    public function queueExport(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $modules = config('reporting.modules', []);

        $validated = $request->validate([
            'module' => ['required', Rule::in(array_keys($modules))],
            'format' => ['required', Rule::in(array_keys(config('reporting.formats', [])))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ], attributes: ['module' => 'modul laporan', 'format' => 'format file']);

        $modConfig = $modules[$validated['module']];
        Gate::authorize($modConfig['permission']);

        $export = ReportExport::query()->create([
            'user_id' => $request->user()->id,
            'module' => $validated['module'],
            'title' => $modConfig['label'],
            'format' => $validated['format'],
            'status' => 'pending',
            'filters' => array_filter([
                'from' => $validated['from'] ?? null,
                'to' => $validated['to'] ?? null,
            ]),
        ]);

        GenerateReportExport::dispatch($export->id);

        $auditLogger->log('reports.queued_export_requested', $export, metadata: [
            'module' => $validated['module'],
            'format' => $validated['format'],
            'sensitive' => in_array($validated['module'], config('reporting.sensitive_modules', []), true),
        ]);

        return back()->with('success', "Ekspor \"{$modConfig['label']}\" dikirim ke antrean pemrosesan.");
    }

    public function downloadExport(Request $request, ReportExport $export, AuditLogger $auditLogger): StreamedResponse
    {
        $user = $request->user();
        $modPermission = config("reporting.modules.{$export->module}.permission");

        abort_unless(
            $export->user_id === $user->id && $modPermission && $user->can($modPermission),
            403,
        );

        $disk = (string) config('reporting.export_disk', 'local');
        abort_unless($export->status === 'completed' && $export->file_path && Storage::disk($disk)->exists($export->file_path), 404);

        $auditLogger->log('reports.queued_export_downloaded', $export, metadata: ['module' => $export->module, 'format' => $export->format]);

        return Storage::disk($disk)->download($export->file_path, $export->filename ?? "export.{$export->format}", [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function exportAudit(Request $request, TabularExporter $exporter, AuditLogger $auditLogger): HttpResponse|StreamedResponse
    {
        Gate::authorize('audit.export');

        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'event' => ['nullable', 'string', 'max:100'],
        ]);

        $from = $request->date('from');
        $to = $request->date('to');
        $event = $request->string('event')->toString();

        $rows = AuditLog::query()
            ->with('user:id,name')
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to->copy()->endOfDay()))
            ->when($event !== '', fn ($q) => $q->where('event', 'like', '%'.addcslashes($event, '%_\\').'%'))
            ->orderByDesc('id')
            ->limit(2000)
            ->get()
            ->map(fn (AuditLog $log) => [
                $log->created_at?->format('d/m/Y H:i:s') ?? '-',
                $log->event,
                $log->user?->name ?? 'Sistem',
                $log->auditable_type ? class_basename($log->auditable_type).'#'.$log->auditable_id : '-',
                $log->reason ?? '-',
                $log->ip_address ?? '-',
            ]);

        $format = $exporter->resolveFormat($request, 'xlsx');
        $auditLogger->log('audit.exported', metadata: ['format' => $format, 'rows' => $rows->count(), 'event' => $event ?: null]);

        return $exporter->stream(
            format: $format,
            filenameBase: 'log-audit',
            title: 'Log Audit Sistem SIMUDD',
            headers: ['Waktu', 'Event', 'Pengguna', 'Subjek', 'Alasan', 'IP'],
            rows: $rows,
        );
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

        $from = $request->date('from') ?? today()->startOfMonth();
        $to = $request->date('to') ?? today();
        $maxDays = (int) config('reporting.max_range_days', 366);

        if ($from->diffInDays($to) > $maxDays) {
            $to = $from->copy()->addDays($maxDays);
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'granularity' => in_array($request->string('granularity')->toString(), ['day', 'week', 'month'], true)
                ? $request->string('granularity')->toString()
                : 'day',
            'hospital_id' => $request->integer('hospital_id') ?: null,
            'blood_group' => $request->string('blood_group')->toString() ?: null,
            'category_id' => $request->integer('category_id') ?: null,
        ];
    }
}
