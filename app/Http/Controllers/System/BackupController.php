<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\BackupRecord;
use App\Models\RestoreLog;
use App\Services\Audit\AuditLogger;
use App\Services\Backup\BackupService;
use App\Services\Backup\RestoreService;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Halaman Backup & Pemulihan khusus administrator.
 */
class BackupController extends Controller
{
    public function __construct(
        protected BackupService $backups,
        protected RestoreService $restores,
        protected AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('backups.view');

        $table = TableQuery::fromRequest(
            $request,
            sortable: ['filename', 'kind', 'format', 'retention_tier', 'size_bytes', 'status', 'created_at'],
            searchable: ['filename', 'checksum_sha256', 'notes'],
            defaultSort: 'created_at',
            defaultDirection: 'desc',
        );

        $kind = $request->string('kind')->toString();
        $query = BackupRecord::query()
            ->with('creator:id,name')
            ->when(in_array($kind, ['database', 'media'], true), fn ($q) => $q->where('kind', $kind));

        $records = $table->apply($query)->through(fn (BackupRecord $item) => [
            'id' => $item->id,
            'filename' => $item->filename,
            'kind' => $item->kind,
            'format' => $item->format,
            'trigger_type' => $item->trigger_type,
            'retention_tier' => $item->retention_tier,
            'retention_label' => config("backup.tiers.{$item->retention_tier}", $item->retention_tier),
            'size_bytes' => $item->size_bytes,
            'checksum_sha256' => $item->checksum_sha256,
            'is_encrypted' => $item->is_encrypted,
            'has_offsite' => $item->offsite_path !== null,
            'offsite_path' => $item->offsite_path,
            'status' => $item->status,
            'status_label' => config("backup.statuses.{$item->status}", $item->status),
            'creator' => $item->creator?->name ?? 'Scheduler Sistem',
            'expires_at' => $item->expires_at?->toIso8601String(),
            'completed_at' => $item->completed_at?->toIso8601String(),
            'created_at' => $item->created_at?->toIso8601String(),
        ]);

        $restoreLogs = RestoreLog::query()
            ->with(['backup:id,filename,kind', 'initiator:id,name'])
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (RestoreLog $log) => [
                'id' => $log->id,
                'filename' => $log->backup?->filename ?? '—',
                'environment' => $log->environment,
                'target_label' => $log->target_label,
                'status' => $log->status,
                'duration_ms' => $log->duration_ms,
                'checksum_verified' => $log->checksum_verified,
                'tables_restored' => $log->tables_restored,
                'approval_reference' => $log->approval_reference,
                'notes' => $log->notes,
                'initiator' => $log->initiator?->name ?? 'Sistem',
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->all();

        $user = $request->user();

        return Inertia::render('backups/index', [
            'records' => $records,
            'query' => [
                'search' => $table->search,
                'sort' => $table->sort,
                'direction' => $table->direction,
                'per_page' => $table->perPage,
            ],
            'filters' => ['kind' => $kind, 'search' => $table->search ?? ''],
            'restoreLogs' => $restoreLogs,
            'policy' => [
                'auto_enabled' => (bool) config('udd.backup.auto_enabled', true),
                'schedule_time' => (string) config('udd.backup.schedule_time', '02:00'),
                'daily_retention_days' => (int) config('udd.backup.daily_retention_days', 7),
                'weekly_retention_weeks' => (int) config('udd.backup.weekly_retention_weeks', 4),
                'monthly_retention_months' => (int) config('udd.backup.monthly_retention_months', 6),
                'offsite_enabled' => (bool) config('udd.backup.offsite_enabled', true),
                'offsite_label' => (string) (config('udd.backup.offsite_label') ?: 'Disk Terpisah Off-Site Terenkripsi'),
                'allow_web_production_restore' => (bool) config('backup.allow_web_production_restore', false),
            ],
            'can' => [
                'create' => $user->can('backups.create'),
                'download' => $user->can('backups.download'),
                'restore' => $user->can('backups.restore'),
                'settings' => $user->can('backup-settings.view') || $user->can('system-settings.view'),
            ],
        ]);
    }

    public function storeDatabase(Request $request): RedirectResponse
    {
        Gate::authorize('backups.create');
        $validated = $request->validate([
            'format' => ['required', Rule::in(['sql', 'sql.gz'])],
            'retention_tier' => ['required', Rule::in(['manual', 'daily', 'weekly', 'monthly'])],
            'includes_schema' => ['boolean'],
            'includes_data' => ['boolean'],
            'includes_indexes' => ['boolean'],
            'includes_foreign_keys' => ['boolean'],
            'includes_triggers' => ['boolean'],
            'includes_routines' => ['boolean'],
            'encrypt' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $record = $this->backups->createDatabaseBackup([
            ...$validated,
            'trigger_type' => 'manual',
        ], $request->user());

        return back()->with('success', "Backup database {$record->filename} berhasil dibuat.");
    }

    public function storeMedia(Request $request): RedirectResponse
    {
        Gate::authorize('backups.create');
        $validated = $request->validate([
            'retention_tier' => ['required', Rule::in(['manual', 'daily', 'weekly', 'monthly'])],
            'encrypt' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $record = $this->backups->createMediaBackup([
            ...$validated,
            'trigger_type' => 'manual',
        ], $request->user());

        return back()->with('success', "Backup media & dokumen {$record->filename} berhasil dibuat.");
    }

    public function download(Request $request, BackupRecord $backup): StreamedResponse
    {
        Gate::authorize('backups.download');
        abort_unless($backup->status === 'completed', 404);

        $bytes = $this->backups->readVerifiedBytes($backup);

        $this->auditLogger->log('backups.downloaded', $backup, newValues: [
            'filename' => $backup->filename,
            'kind' => $backup->kind,
            'checksum_sha256' => $backup->checksum_sha256,
            'ip' => $request->ip(),
        ]);

        $downloadName = str_ends_with($backup->filename, '.enc') ? substr($backup->filename, 0, -4) : $backup->filename;

        return response()->streamDownload(function () use ($bytes): void {
            echo $bytes;
        }, $downloadName, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function testRestore(Request $request, BackupRecord $backup): RedirectResponse
    {
        Gate::authorize('backups.restore');
        abort_unless($backup->status === 'completed', 422);

        $log = $this->restores->testIsolatedRestore($backup, $request->user(), $request->string('notes')->toString() ?: null);

        if ($log->status !== 'completed') {
            return back()->with('error', "Uji restore gagal: {$log->notes}");
        }

        return back()->with('success', "Uji restore terisolasi berhasil ({$log->tables_restored} objek, {$log->duration_ms} ms).");
    }

    public function restoreProduction(Request $request, BackupRecord $backup): RedirectResponse
    {
        Gate::authorize('backups.restore');
        abort_unless($backup->status === 'completed', 422);

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'confirmation_phrase' => ['required', 'string', 'max:250'],
            'approval_reference' => ['required', 'string', 'max:150'],
            'acknowledge_downtime' => ['required', 'accepted'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], attributes: [
            'current_password' => 'kata sandi saat ini',
            'confirmation_phrase' => 'frasa konfirmasi',
            'approval_reference' => 'referensi persetujuan pimpinan',
            'acknowledge_downtime' => 'persetujuan pemulihan produksi',
        ]);

        $this->restores->guardAndExecuteProductionRestore($backup, $validated, $request->user(), fromCli: false);

        return back()->with('success', 'Pemulihan produksi selesai dicatat dan diverifikasi.');
    }

    public function prune(Request $request): RedirectResponse
    {
        Gate::authorize('backups.create');
        $count = $this->backups->pruneExpired();

        return back()->with('success', "{$count} arsip backup kedaluwarsa dibersihkan sesuai retensi.");
    }
}
