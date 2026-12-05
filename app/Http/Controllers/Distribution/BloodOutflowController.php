<?php

namespace App\Http\Controllers\Distribution;

use App\Http\Controllers\Controller;
use App\Models\BloodRequestAllocation;
use App\Models\Hospital;
use App\Models\ReferenceItem;
use App\Services\Audit\AuditLogger;
use App\Services\Distribution\BloodOutflowService;
use App\Services\Reporting\TabularExporter;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Daftar pengeluaran darah, detail jejak pemakaian unit darah, dan laporannya.
 */
class BloodOutflowController extends Controller
{
    public function __construct(
        private BloodOutflowService $service,
        private AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('distributions.view');
        $filters = $this->service->filtersFromRequest($request);
        ['paginator' => $paginator, 'table' => $table] = $this->service->paginate($request, $filters);
        $user = $request->user();

        $paginator->through(fn (BloodRequestAllocation $allocation) => $this->service->formatRow($allocation, $user));

        return Inertia::render('distributions/index', [
            'records' => $paginator,
            'query' => [
                'search' => $table->search,
                'sort' => $table->sort,
                'direction' => $table->direction,
                'per_page' => $table->perPage,
            ],
            'filters' => $filters,
            'options' => $this->filterOptions(),
            'can' => [
                'export' => $user->can('distributions.export'),
                'print' => $user->can('distributions.print'),
                'report' => $user->can('distribution-reports.view'),
                'view_patient' => $user->can('distributions.view-patient'),
            ],
        ]);
    }

    public function show(Request $request, BloodRequestAllocation $allocation): Response
    {
        Gate::authorize('distributions.view');
        abort_unless($allocation->status === 'dispatched' && $allocation->dispatch_id !== null, 404);

        return Inertia::render('distributions/show', [
            ...$this->service->detailPayload($allocation, $request->user()),
            'options' => [
                'hospital_statuses' => collect(config('stock.hospital_statuses', []))
                    ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                    ->values()
                    ->all(),
            ],
        ]);
    }

    public function report(Request $request): Response
    {
        Gate::authorize('distribution-reports.view');
        $filters = $this->service->filtersFromRequest($request, defaultRange: true);

        return Inertia::render('distributions/report', [
            'report' => $this->service->reportSummary($filters),
            'filters' => $filters,
            'options' => $this->filterOptions(),
            'can' => [
                'export' => $request->user()->can('distribution-reports.export'),
                'view_outflows' => $request->user()->can('distributions.view'),
            ],
        ]);
    }

    public function export(Request $request, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('distributions.export');
        $filters = $this->service->filtersFromRequest($request);
        $format = $exporter->resolveFormat($request, 'csv');
        $rows = $this->service->exportRows($filters, $request->user(), allowUnmaskedPatient: false);

        $this->auditLogger->log('distributions.exported', metadata: [
            'format' => $format,
            'rows' => count($rows),
            'filters' => $filters,
        ]);

        return $exporter->stream(
            format: $format,
            filenameBase: 'pengeluaran-darah',
            title: 'Daftar Pengeluaran & Status Pemakaian Darah',
            headers: $this->service->exportHeaders(),
            rows: $rows,
            infoLines: $this->exportInfoLines($filters),
        );
    }

    public function reportExport(Request $request, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('distribution-reports.export');
        $filters = $this->service->filtersFromRequest($request, defaultRange: true);
        $format = $exporter->resolveFormat($request, 'csv');
        $rows = $this->service->exportRows($filters, $request->user(), allowUnmaskedPatient: false);

        $this->auditLogger->log('distribution_usage_reports.exported', metadata: [
            'format' => $format,
            'rows' => count($rows),
            'filters' => $filters,
        ]);

        return $exporter->stream(
            format: $format,
            filenameBase: 'laporan-pemakaian-darah',
            title: 'Laporan Pengeluaran & Status Pemakaian Darah',
            headers: $this->service->exportHeaders(),
            rows: $rows,
            infoLines: $this->exportInfoLines($filters),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function filterOptions(): array
    {
        return [
            'hospitals' => Hospital::query()->orderBy('name')->get(['id', 'name']),
            'components' => ReferenceItem::query()->where('type', 'blood-components')->orderBy('code')->get(['id', 'code', 'name']),
            'abo' => config('stock.abo', ['A', 'B', 'AB', 'O']),
            'hospital_statuses' => collect(config('stock.hospital_statuses', []))
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return list<string>
     */
    private function exportInfoLines(array $filters): array
    {
        $lines = [];
        if (($filters['from'] ?? '') !== '' || ($filters['to'] ?? '') !== '') {
            $lines[] = 'Periode: '.($filters['from'] ?: '...').' s.d. '.($filters['to'] ?: '...');
        }
        if (($filters['hospital_status'] ?? '') !== '') {
            $lines[] = 'Status RS: '.config("stock.hospital_statuses.{$filters['hospital_status']}", $filters['hospital_status']);
        }

        return $lines;
    }
}
