<?php

namespace App\Http\Controllers\Distribution;

use App\Http\Controllers\Controller;
use App\Models\BloodRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Reporting\TabularExporter;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan distribusi dari transaksi distribusi yang sah (alokasi terkirim),
 * bukan perkiraan.
 */
class DistributionReportController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('distribution-reports.view');
        [$from, $to] = $this->range($request);

        return Inertia::render('requests/report', [
            'report' => $this->build($from, $to),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'can' => ['export' => $request->user()->can('distribution-reports.export')],
        ]);
    }

    public function export(Request $request, AuditLogger $auditLogger, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('distribution-reports.export');
        [$from, $to] = $this->range($request);
        $rows = $this->rows($from, $to);
        $format = $exporter->resolveFormat($request, 'csv');
        $auditLogger->log('distribution_reports.exported', metadata: ['format' => $format, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'rows' => $rows->count()]);

        if ($format !== 'csv') {
            return $exporter->stream(
                format: $format,
                filenameBase: "distribusi-{$from->toDateString()}-{$to->toDateString()}",
                title: 'Laporan Distribusi Darah',
                headers: ['Tanggal Kirim', 'No. Serah Terima', 'No. Permintaan', 'Rumah Sakit', 'No. Produk', 'Komponen', 'Gol. Darah', 'Status di RS'],
                rows: $rows->map(fn ($row) => [
                    Carbon::parse($row->dispatched_at)->format('d/m/Y H:i'), $row->dispatch_number, $row->request_number, $row->hospital,
                    $row->component_number, $row->component, $row->abo.(config("stock.rh.{$row->rh}") ?? ''), config("stock.hospital_statuses.{$row->hospital_status}"),
                ]),
                infoLines: ["Periode: {$from->toDateString()} s.d. {$to->toDateString()}"],
            );
        }

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Tanggal Kirim', 'No. Serah Terima', 'No. Permintaan', 'Rumah Sakit', 'No. Produk', 'Komponen', 'Gol. Darah', 'Status di RS'], ';');

            foreach ($rows as $row) {
                fputcsv($handle, [
                    Carbon::parse($row->dispatched_at)->format('d/m/Y H:i'), $row->dispatch_number, $row->request_number, $row->hospital,
                    $row->component_number, $row->component, $row->abo.(config("stock.rh.{$row->rh}") ?? ''), config("stock.hospital_statuses.{$row->hospital_status}"),
                ], ';');
            }

            fclose($handle);
        }, "distribusi-{$from->toDateString()}-{$to->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Collection<int, object>
     */
    protected function rows(Carbon $from, Carbon $to): Collection
    {
        return DB::table('blood_request_allocations as a')
            ->join('blood_dispatches as d', 'd.id', '=', 'a.dispatch_id')
            ->join('blood_requests as r', 'r.id', '=', 'a.blood_request_id')
            ->join('blood_components as c', 'c.id', '=', 'a.blood_component_id')
            ->join('reference_items as t', 't.id', '=', 'c.component_type_id')
            ->leftJoin('hospitals as h', 'h.id', '=', 'd.hospital_id')
            ->where('a.status', 'dispatched')
            ->whereBetween('d.dispatched_at', [$from, $to])
            ->orderBy('d.dispatched_at')
            ->get(['d.dispatched_at', 'd.dispatch_number', 'r.request_number', 'h.name as hospital', 'c.component_number', 't.code as component', 'c.abo', 'c.rh', 'a.hospital_status']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function build(Carbon $from, Carbon $to): array
    {
        $rows = $this->rows($from, $to);
        $requests = BloodRequest::query()->whereBetween('created_at', [$from, $to])->get(['status', 'urgency']);

        $group = fn (callable $key) => $rows->groupBy($key)->map(fn (Collection $items, string $label) => ['label' => $label, 'total' => $items->count()])->sortByDesc('total')->values()->all();

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'total' => $rows->count(),
            'byHospital' => $group(fn ($row) => $row->hospital ?? '—'),
            'byComponent' => $group(fn ($row) => $row->component),
            'byBloodGroup' => $group(fn ($row) => $row->abo.(config("stock.rh.{$row->rh}") ?? '')),
            'byHospitalStatus' => $rows->groupBy('hospital_status')->map(fn (Collection $items, string $status) => ['label' => config("stock.hospital_statuses.{$status}", $status), 'status' => $status, 'total' => $items->count()])->values()->all(),
            'requests' => [
                'total' => $requests->count(),
                'byStatus' => $requests->groupBy('status')->map(fn (Collection $items, string $status) => ['label' => config("stock.request_statuses.{$status}"), 'total' => $items->count()])->values()->all(),
            ],
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function range(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = ($request->date('from') ?? today()->startOfMonth())->startOfDay();
        $to = ($request->date('to') ?? today())->endOfDay();

        if ($from->diffInDays($to) > 366) {
            $to = $from->copy()->addDays(366)->endOfDay();
        }

        return [$from, $to];
    }
}
