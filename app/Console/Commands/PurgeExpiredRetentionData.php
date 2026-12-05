<?php

namespace App\Console\Commands;

use App\Models\ReportExport;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Menjalankan kebijakan retensi dan pemusnahan data sementara (ekspor usang & log audit lewat batas simpan).
 */
class PurgeExpiredRetentionData extends Command
{
    protected $signature = 'retention:purge {--dry-run : Simulasikan penghapusan tanpa mengubah data}';

    protected $description = 'Bersihkan berkas ekspor kedaluwarsa dan log audit yang melewati masa retensi kebijakan UDD';

    public function handle(AuditLogger $auditLogger): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $exportDays = max(1, (int) config('reporting.export_retention_days', 7));
        $auditDays = max(30, (int) config('udd.audit.retention_days', 365));
        $exportDisk = (string) config('reporting.export_disk', 'local');

        $expiredExports = ReportExport::query()
            ->where(function ($q) use ($exportDays): void {
                $q->whereNotNull('expires_at')->where('expires_at', '<', now())
                    ->orWhere(fn ($sub) => $sub->whereNull('expires_at')->where('created_at', '<', now()->subDays($exportDays)));
            })
            ->get();

        $exportCount = $expiredExports->count();
        $auditCutoff = now()->subDays($auditDays);
        $agedAuditCount = DB::table('audit_logs')->where('created_at', '<', $auditCutoff)->count();

        if ($dryRun) {
            $this->info("[Dry-Run] Ekspor usang: {$exportCount}, log audit melewati {$auditDays} hari: {$agedAuditCount}.");

            return self::SUCCESS;
        }

        foreach ($expiredExports as $export) {
            if ($export->file_path && Storage::disk($exportDisk)->exists($export->file_path)) {
                Storage::disk($exportDisk)->delete($export->file_path);
            }
            $export->delete();
        }

        if ($agedAuditCount > 0) {
            // Pembersihan retensi resmi dilakukan di level database karena model AuditLog bersifat append-only untuk operasi aplikasi.
            DB::table('audit_logs')->where('created_at', '<', $auditCutoff)->delete();
        }

        $auditLogger->log('retention.purged', newValues: [
            'purged_exports' => $exportCount,
            'purged_audit_logs' => $agedAuditCount,
            'export_retention_days' => $exportDays,
            'audit_retention_days' => $auditDays,
        ]);

        $this->info("Retensi dijalankan: {$exportCount} ekspor dihapus, {$agedAuditCount} log audit lama dimusnahkan.");

        return self::SUCCESS;
    }
}
