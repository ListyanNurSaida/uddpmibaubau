<?php

namespace App\Http\Controllers\Donor;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Donor\DonorReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DonorReportController extends Controller
{
    protected const MAX_DAYS = 366;

    public function index(Request $request, DonorReport $report): Response
    {
        Gate::authorize('donor-reports.view');
        [$from, $to] = $this->range($request);

        return Inertia::render('donors/report', [
            'report' => $report->build($from, $to),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'categories' => config('donor.categories'),
            'can' => [
                'export' => $request->user()->can('donor-reports.export'),
                'print' => $request->user()->can('donor-reports.print'),
            ],
        ]);
    }

    public function export(Request $request, DonorReport $report, AuditLogger $auditLogger): StreamedResponse
    {
        Gate::authorize('donor-reports.export');
        [$from, $to] = $this->range($request);
        $data = $report->build($from, $to);
        $categories = config('donor.categories');

        $auditLogger->log('donor_reports.exported', metadata: $data['period']);

        return response()->streamDownload(function () use ($data, $categories): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Laporan Donor Sukarela & Pengganti', $data['period']['from'].' s.d. '.$data['period']['to']], ';');
            fputcsv($handle, [], ';');
            fputcsv($handle, ['Ringkasan', 'Jumlah'], ';');

            foreach ([
                'donations' => 'Donasi berhasil', 'voluntary' => $categories['voluntary'], 'replacement' => $categories['replacement'],
                'incomplete' => 'Pengambilan tidak tuntas', 'voided' => 'Dibatalkan', 'unique_donors' => 'Pendonor unik',
                'first_time_donors' => 'Pendonor pertama kali', 'new_registrations' => 'Registrasi baru', 'screenings' => 'Skrining',
                'deferrals' => 'Penangguhan/tidak layak', 'volume_ml' => 'Total volume (ml)',
            ] as $key => $label) {
                fputcsv($handle, [$label, $data['summary'][$key]], ';');
            }

            foreach (['byBloodGroup' => 'Golongan darah', 'byGender' => 'Jenis kelamin', 'byLocation' => 'Lokasi', 'screeningDecisions' => 'Keputusan skrining'] as $key => $title) {
                fputcsv($handle, [], ';');
                fputcsv($handle, [$title, ...array_values($categories), 'Total'], ';');

                foreach ($data[$key] as $row) {
                    fputcsv($handle, [$row['label'], ...array_map(fn ($category) => $row[$category], array_keys($categories)), $row['total']], ';');
                }
            }

            fputcsv($handle, [], ';');
            fputcsv($handle, ['Tanggal', ...array_values($categories), 'Total'], ';');

            foreach ($data['daily'] as $row) {
                fputcsv($handle, [Carbon::parse($row['date'])->format('d/m/Y'), $row['voluntary'], $row['replacement'], $row['total']], ';');
            }

            fclose($handle);
        }, "laporan-donor-{$data['period']['from']}-{$data['period']['to']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function range(Request $request): array
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = $request->date('from') ?? today()->startOfMonth();
        $to = $request->date('to') ?? today();

        if ($from->diffInDays($to) > self::MAX_DAYS) {
            $to = $from->copy()->addDays(self::MAX_DAYS);
        }

        return [$from, $to];
    }
}
