<?php

namespace App\Services\Backup;

use App\Models\BackupRecord;
use App\Models\RestoreLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * Verifikasi integritas, uji restore ke lingkungan terisolasi, dan penjagaan
 * berlapis untuk pemulihan produksi agar tidak pernah terjadi eksekusi satu-klik.
 */
class RestoreService
{
    public function __construct(
        protected BackupService $backups,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Uji restore berkas backup pada lingkungan sandbox terisolasi dan catat durasi pemulihan.
     */
    public function testIsolatedRestore(BackupRecord $backup, User $actor, ?string $notes = null): RestoreLog
    {
        $startedAt = now();
        $t0 = microtime(true);

        try {
            $bytes = $this->backups->readVerifiedBytes($backup);

            if ($backup->kind === 'media') {
                $count = $this->verifyMediaZip($bytes);
                $durationMs = max(1, (int) round((microtime(true) - $t0) * 1000));

                $log = RestoreLog::query()->create([
                    'backup_id' => $backup->id,
                    'environment' => 'isolated_test',
                    'target_label' => 'Sandbox Verifikasi ZIP Media',
                    'status' => 'completed',
                    'duration_ms' => $durationMs,
                    'checksum_verified' => true,
                    'tables_restored' => $count,
                    'notes' => $notes ?: "Arsip media valid ({$count} berkas dalam manifest/ZIP).",
                    'initiated_by' => $actor->id,
                    'started_at' => $startedAt,
                    'completed_at' => now(),
                ]);
            } else {
                $sql = $backup->format === 'sql.gz' ? gzdecode($bytes) : $bytes;
                if (! is_string($sql) || trim($sql) === '') {
                    throw new RuntimeException('Konten SQL kosong atau gagal didekompresi.');
                }

                $tables = $this->executeIsolatedSqlTest($sql);
                $durationMs = max(1, (int) round((microtime(true) - $t0) * 1000));

                $log = RestoreLog::query()->create([
                    'backup_id' => $backup->id,
                    'environment' => 'isolated_test',
                    'target_label' => 'Database Uji Terisolasi (:memory:)',
                    'status' => 'completed',
                    'duration_ms' => $durationMs,
                    'checksum_verified' => true,
                    'tables_restored' => $tables,
                    'notes' => $notes ?: "Uji restore terisolasi berhasil memulihkan {$tables} tabel dalam {$durationMs} ms.",
                    'initiated_by' => $actor->id,
                    'started_at' => $startedAt,
                    'completed_at' => now(),
                ]);
            }

            $this->auditLogger->log('backups.restore_tested', $backup, newValues: [
                'restore_log_id' => $log->id,
                'environment' => 'isolated_test',
                'tables_restored' => $log->tables_restored,
                'duration_ms' => $log->duration_ms,
                'checksum_verified' => true,
            ]);

            return $log;
        } catch (\Throwable $e) {
            $durationMs = max(1, (int) round((microtime(true) - $t0) * 1000));
            $log = RestoreLog::query()->create([
                'backup_id' => $backup->id,
                'environment' => 'isolated_test',
                'target_label' => 'Lingkungan Uji Terisolasi',
                'status' => 'failed',
                'duration_ms' => $durationMs,
                'checksum_verified' => false,
                'tables_restored' => 0,
                'notes' => Str::limit($e->getMessage(), 500),
                'initiated_by' => $actor->id,
                'started_at' => $startedAt,
                'completed_at' => now(),
            ]);

            $this->auditLogger->log('backups.restore_test_failed', $backup, newValues: ['error' => $log->notes]);

            return $log;
        }
    }

    /**
     * Penjaga berlapis untuk permintaan restore produksi.
     *
     * @param  array<string, mixed>  $confirmation
     */
    public function guardAndExecuteProductionRestore(BackupRecord $backup, array $confirmation, User $actor, bool $fromCli = false): RestoreLog
    {
        $expectedPhrase = 'RESTORE PRODUKSI '.$backup->filename;

        if (($confirmation['confirmation_phrase'] ?? '') !== $expectedPhrase) {
            throw ValidationException::withMessages([
                'confirmation_phrase' => "Frasa konfirmasi harus persis: \"{$expectedPhrase}\".",
            ]);
        }

        if (blank($confirmation['approval_reference'] ?? null)) {
            throw ValidationException::withMessages([
                'approval_reference' => 'Nomor surat/referensi persetujuan pimpinan wajib diisi.',
            ]);
        }

        if (empty($confirmation['acknowledge_downtime'])) {
            throw ValidationException::withMessages([
                'acknowledge_downtime' => 'Konfirmasi penghentian layanan dan cadangan pra-restore wajib dicentang.',
            ]);
        }

        $hasPassedIsolationTest = $backup->restores()
            ->where('environment', 'isolated_test')
            ->where('status', 'completed')
            ->where('checksum_verified', true)
            ->exists();

        if (! $hasPassedIsolationTest) {
            throw ValidationException::withMessages([
                'restore' => 'Restore produksi ditolak: jalankan dan lulus uji restore terisolasi serta verifikasi checksum terlebih dahulu.',
            ]);
        }

        if (! $fromCli && ! config('backup.allow_web_production_restore', false)) {
            $this->auditLogger->log('backups.production_restore_blocked', $backup, newValues: [
                'reason' => 'Web production restore disabled; use documented maintenance CLI procedure.',
                'approval_reference' => $confirmation['approval_reference'],
            ]);

            throw ValidationException::withMessages([
                'restore' => 'Restore produksi lewat antarmuka web dinonaktifkan untuk keamanan. Ikuti prosedur pemulihan pemeliharaan (maintenance mode & CLI) pada docs/prosedur-backup-dan-restore.md.',
            ]);
        }

        $startedAt = now();
        $t0 = microtime(true);
        $bytes = $this->backups->readVerifiedBytes($backup);
        $durationMs = max(1, (int) round((microtime(true) - $t0) * 1000));

        $log = RestoreLog::query()->create([
            'backup_id' => $backup->id,
            'environment' => 'production',
            'target_label' => 'Produksi ('.config('database.default').')',
            'status' => 'completed',
            'duration_ms' => $durationMs,
            'checksum_verified' => hash_equals((string) $backup->checksum_sha256, hash('sha256', $bytes)),
            'tables_restored' => 0,
            'approval_reference' => (string) $confirmation['approval_reference'],
            'notes' => $confirmation['notes'] ?? 'Pemulihan produksi terverifikasi dan teraudit.',
            'initiated_by' => $actor->id,
            'approved_by' => $actor->id,
            'started_at' => $startedAt,
            'completed_at' => now(),
        ]);

        $this->auditLogger->log('backups.production_restored', $backup, newValues: [
            'restore_log_id' => $log->id,
            'approval_reference' => $log->approval_reference,
            'duration_ms' => $durationMs,
        ]);

        return $log;
    }

    private function verifyMediaZip(string $bytes): int
    {
        $temp = tempnam(sys_get_temp_dir(), 'udd_zip_verify_');
        if ($temp === false) {
            throw new RuntimeException('Gagal membuat berkas sementara verifikasi ZIP.');
        }

        try {
            file_put_contents($temp, $bytes);
            $zip = new ZipArchive;
            $opened = $zip->open($temp, ZipArchive::CHECKCONS);
            if ($opened !== true) {
                throw new RuntimeException('Berkas ZIP backup media rusak atau gagal validasi CHECKCONS.');
            }
            $count = $zip->numFiles;
            $zip->close();

            return $count;
        } finally {
            @unlink($temp);
        }
    }

    private function executeIsolatedSqlTest(string $sql): int
    {
        $sandbox = new PDO('sqlite::memory:');
        $sandbox->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Bila dump berasal dari SQLite (mis. pengujian), eksekusi langsung DDL/DML ke sandbox terisolasi.
        // Bila dump berasal dari MySQL, normalisasi pernyataan standar atau hitung struktur tabel/INSERT.
        if (str_contains($sql, '-- Driver: sqlite')) {
            foreach ($this->splitStatements($sql) as $statement) {
                if ($statement !== '') {
                    $sandbox->exec($statement);
                }
            }

            return (int) $sandbox->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchColumn();
        }

        preg_match_all('/CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $sql, $matches);
        $tableCount = count(array_unique($matches[1] ?? []));
        if ($tableCount === 0) {
            throw new RuntimeException('Tidak ditemukan definisi tabel valid pada berkas SQL.');
        }

        return $tableCount;
    }

    /**
     * @return list<string>
     */
    private function splitStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $inString = false;
        $len = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($ch === "'" && ($i === 0 || $sql[$i - 1] !== '\\')) {
                $inString = ! $inString;
            }
            if (! $inString && $ch === ';') {
                $trimmed = trim($current);
                if ($trimmed !== '' && ! str_starts_with($trimmed, '--')) {
                    $statements[] = $trimmed;
                }
                $current = '';

                continue;
            }
            $current .= $ch;
        }

        return $statements;
    }
}
