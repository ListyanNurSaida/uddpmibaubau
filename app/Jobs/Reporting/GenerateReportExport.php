<?php

namespace App\Jobs\Reporting;

use App\Models\ReportExport;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\ReportExportReadyNotification;
use App\Services\Reporting\ExportDatasetResolver;
use App\Services\Reporting\TabularExporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Job antrean untuk memproses ekspor ukuran besar ke penyimpanan privat
 * agar tidak menghambat request HTTP (Task 15, PRD 14).
 */
class GenerateReportExport implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $reportExportId) {}

    public function handle(
        ExportDatasetResolver $resolver,
        TabularExporter $exporter,
        AuditLogger $auditLogger,
    ): void {
        $export = ReportExport::query()->with('user')->find($this->reportExportId);
        if ($export === null) {
            return;
        }

        $export->update(['status' => 'processing']);

        try {
            $dataset = $resolver->resolve($export->module, (array) ($export->filters ?? []));
            $disk = (string) config('reporting.export_disk', 'local');
            $filename = $exporter->filename($export->module, $export->format);
            $path = "exports/{$export->user_id}/{$filename}";

            $rowCount = $exporter->writeToStorage(
                format: $export->format,
                disk: $disk,
                path: $path,
                title: $dataset['title'],
                headers: $dataset['headers'],
                rows: $dataset['rows'],
                infoLines: $dataset['info_lines'],
            );

            $retentionDays = (int) config('reporting.export_retention_days', 7);

            $export->update([
                'status' => 'completed',
                'file_path' => $path,
                'filename' => $filename,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'expires_at' => now()->addDays($retentionDays),
            ]);

            $auditLogger->log('reports.queued_export_completed', $export, metadata: [
                'module' => $export->module,
                'format' => $export->format,
                'rows' => $rowCount,
            ]);

            $export->user?->notify(new ReportExportReadyNotification($export));
        } catch (Throwable $e) {
            $export->update([
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ]);

            throw $e;
        }
    }
}
