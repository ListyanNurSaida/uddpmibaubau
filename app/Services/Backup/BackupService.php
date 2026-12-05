<?php

namespace App\Services\Backup;

use App\Models\BackupRecord;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Eksekusi backup database MySQL (.sql / .sql.gz), backup terpisah dokumen/media (.zip),
 * enkripsi salinan off-site, verifikasi checksum SHA-256, dan retensi harian/mingguan/bulanan.
 */
class BackupService
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * @param  array<string, mixed>  $options
     */
    public function createDatabaseBackup(array $options = [], ?User $actor = null): BackupRecord
    {
        $startedAt = now();
        $format = ($options['format'] ?? 'sql.gz') === 'sql' ? 'sql' : 'sql.gz';
        $triggerType = in_array($options['trigger_type'] ?? 'manual', ['manual', 'scheduled'], true) ? $options['trigger_type'] : 'manual';
        $tier = array_key_exists((string) ($options['retention_tier'] ?? 'daily'), config('backup.tiers', []))
            ? (string) $options['retention_tier']
            : 'daily';

        $includeSchema = (bool) ($options['includes_schema'] ?? true);
        $includeData = (bool) ($options['includes_data'] ?? true);
        $includeIndexes = (bool) ($options['includes_indexes'] ?? true);
        $includeForeignKeys = (bool) ($options['includes_foreign_keys'] ?? true);
        $includeTriggers = (bool) ($options['includes_triggers'] ?? true);
        $includeRoutines = (bool) ($options['includes_routines'] ?? true);

        $encryptPrimary = (bool) ($options['encrypt'] ?? config('backup.encrypt_primary', false));
        $primaryDisk = (string) config('backup.disk', 'local');
        $offsiteDisk = (string) config('backup.offsite_disk', 'backups_offsite');
        $offsiteEnabled = (bool) config('udd.backup.offsite_enabled', true);

        $prefix = (string) config('backup.system_prefix', 'udd-pmi-baubau');
        $stamp = $startedAt->format('Ymd-His');
        $baseName = "{$prefix}-db-{$stamp}-{$tier}.{$format}".($encryptPrimary ? '.enc' : '');
        $path = "backups/database/{$baseName}";

        $record = BackupRecord::query()->create([
            'filename' => $baseName,
            'kind' => 'database',
            'format' => $format,
            'trigger_type' => $triggerType,
            'retention_tier' => $tier,
            'disk' => $primaryDisk,
            'path' => $path,
            'is_encrypted' => $encryptPrimary,
            'encryption_cipher' => $encryptPrimary ? 'AES-256-CBC (Laravel Crypt)' : null,
            'includes_schema' => $includeSchema,
            'includes_data' => $includeData,
            'includes_indexes' => $includeIndexes,
            'includes_foreign_keys' => $includeForeignKeys,
            'includes_triggers' => $includeTriggers,
            'includes_routines' => $includeRoutines,
            'status' => 'running',
            'notes' => $options['notes'] ?? null,
            'expires_at' => $this->resolveExpiry($tier, $startedAt),
            'created_by' => $actor?->id,
            'started_at' => $startedAt,
        ]);

        try {
            $sql = $this->dumpDatabaseSql(
                includeSchema: $includeSchema,
                includeData: $includeData,
                includeIndexes: $includeIndexes,
                includeForeignKeys: $includeForeignKeys,
                includeTriggers: $includeTriggers,
                includeRoutines: $includeRoutines,
            );

            $rawBytes = $format === 'sql.gz' ? gzencode($sql, 6) : $sql;
            if (! is_string($rawBytes)) {
                throw new RuntimeException('Gagal mengompresi hasil dump database.');
            }

            $checksum = hash('sha256', $rawBytes);
            $primaryBytes = $encryptPrimary ? $this->encryptBytes($rawBytes) : $rawBytes;

            Storage::disk($primaryDisk)->put($path, $primaryBytes);

            $offsitePath = null;
            $storedOffsiteDisk = null;
            if ($offsiteEnabled) {
                $encryptOffsite = (bool) config('backup.encrypt_offsite', true);
                $offsiteFilename = "{$prefix}-db-{$stamp}-{$tier}.{$format}".($encryptOffsite ? '.enc' : '');
                $offsitePath = "database/{$offsiteFilename}";
                $offsiteBytes = $encryptOffsite ? $this->encryptBytes($rawBytes) : $rawBytes;
                Storage::disk($offsiteDisk)->put($offsitePath, $offsiteBytes);
                $storedOffsiteDisk = $offsiteDisk;
            }

            $record->forceFill([
                'status' => 'completed',
                'size_bytes' => strlen($rawBytes),
                'checksum_sha256' => $checksum,
                'offsite_disk' => $storedOffsiteDisk,
                'offsite_path' => $offsitePath,
                'completed_at' => now(),
            ])->save();

            $this->auditLogger->log('backups.database_created', $record, newValues: [
                'filename' => $record->filename,
                'format' => $record->format,
                'tier' => $record->retention_tier,
                'size_bytes' => $record->size_bytes,
                'checksum_sha256' => $record->checksum_sha256,
                'encrypted' => $record->is_encrypted,
                'offsite' => $storedOffsiteDisk !== null,
            ]);
        } catch (\Throwable $e) {
            $record->forceFill([
                'status' => 'failed',
                'error_message' => Str::limit($e->getMessage(), 1000),
                'completed_at' => now(),
            ])->save();

            $this->auditLogger->log('backups.database_failed', $record, newValues: ['error' => $record->error_message]);

            throw $e;
        }

        return $record->fresh();
    }

    /**
     * Buat arsip terpisah untuk seluruh media & dokumen unggahan (private + public storage).
     *
     * @param  array<string, mixed>  $options
     */
    public function createMediaBackup(array $options = [], ?User $actor = null): BackupRecord
    {
        $startedAt = now();
        $triggerType = in_array($options['trigger_type'] ?? 'manual', ['manual', 'scheduled'], true) ? $options['trigger_type'] : 'manual';
        $tier = array_key_exists((string) ($options['retention_tier'] ?? 'daily'), config('backup.tiers', []))
            ? (string) $options['retention_tier']
            : 'daily';
        $encryptPrimary = (bool) ($options['encrypt'] ?? config('backup.encrypt_primary', false));
        $primaryDisk = (string) config('backup.disk', 'local');
        $offsiteDisk = (string) config('backup.offsite_disk', 'backups_offsite');
        $offsiteEnabled = (bool) config('udd.backup.offsite_enabled', true);

        $prefix = (string) config('backup.system_prefix', 'udd-pmi-baubau');
        $stamp = $startedAt->format('Ymd-His');
        $filename = "{$prefix}-media-{$stamp}-{$tier}.zip".($encryptPrimary ? '.enc' : '');
        $path = "backups/media/{$filename}";

        $record = BackupRecord::query()->create([
            'filename' => $filename,
            'kind' => 'media',
            'format' => 'zip',
            'trigger_type' => $triggerType,
            'retention_tier' => $tier,
            'disk' => $primaryDisk,
            'path' => $path,
            'is_encrypted' => $encryptPrimary,
            'encryption_cipher' => $encryptPrimary ? 'AES-256-CBC (Laravel Crypt)' : null,
            'includes_schema' => false,
            'includes_data' => false,
            'includes_indexes' => false,
            'includes_foreign_keys' => false,
            'includes_triggers' => false,
            'includes_routines' => false,
            'status' => 'running',
            'notes' => $options['notes'] ?? 'Arsip terpisah dokumen/foto media unggahan',
            'expires_at' => $this->resolveExpiry($tier, $startedAt),
            'created_by' => $actor?->id,
            'started_at' => $startedAt,
        ]);

        $tempZip = tempnam(sys_get_temp_dir(), 'udd_media_');
        if ($tempZip === false) {
            throw new RuntimeException('Gagal membuat berkas sementara arsip media.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($tempZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuka ZipArchive untuk backup media.');
            }

            $manifest = [];
            $manifest = array_merge($manifest, $this->appendDirectoryToZip($zip, storage_path('app/private'), 'private', ['backups', 'exports', 'backups-offsite']));
            $manifest = array_merge($manifest, $this->appendDirectoryToZip($zip, storage_path('app/public'), 'public', []));

            $zip->addFromString('manifest.json', json_encode([
                'system' => config('udd.name'),
                'generated_at' => $startedAt->toIso8601String(),
                'file_count' => count($manifest),
                'files' => $manifest,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $zip->close();

            $rawBytes = file_get_contents($tempZip);
            if (! is_string($rawBytes)) {
                throw new RuntimeException('Gagal membaca hasil arsip media.');
            }

            $checksum = hash('sha256', $rawBytes);
            $primaryBytes = $encryptPrimary ? $this->encryptBytes($rawBytes) : $rawBytes;
            Storage::disk($primaryDisk)->put($path, $primaryBytes);

            $offsitePath = null;
            $storedOffsiteDisk = null;
            if ($offsiteEnabled) {
                $encryptOffsite = (bool) config('backup.encrypt_offsite', true);
                $offsiteFilename = "{$prefix}-media-{$stamp}-{$tier}.zip".($encryptOffsite ? '.enc' : '');
                $offsitePath = "media/{$offsiteFilename}";
                $offsiteBytes = $encryptOffsite ? $this->encryptBytes($rawBytes) : $rawBytes;
                Storage::disk($offsiteDisk)->put($offsitePath, $offsiteBytes);
                $storedOffsiteDisk = $offsiteDisk;
            }

            $record->forceFill([
                'status' => 'completed',
                'size_bytes' => strlen($rawBytes),
                'checksum_sha256' => $checksum,
                'offsite_disk' => $storedOffsiteDisk,
                'offsite_path' => $offsitePath,
                'completed_at' => now(),
            ])->save();

            $this->auditLogger->log('backups.media_created', $record, newValues: [
                'filename' => $record->filename,
                'file_count' => count($manifest),
                'size_bytes' => $record->size_bytes,
                'checksum_sha256' => $record->checksum_sha256,
            ]);
        } catch (\Throwable $e) {
            $record->forceFill([
                'status' => 'failed',
                'error_message' => Str::limit($e->getMessage(), 1000),
                'completed_at' => now(),
            ])->save();

            throw $e;
        } finally {
            @unlink($tempZip);
        }

        return $record->fresh();
    }

    /**
     * Baca dan verifikasi integritas SHA-256 berkas backup (dekripsi bila terenkripsi).
     */
    public function readVerifiedBytes(BackupRecord $backup): string
    {
        if (Storage::disk($backup->disk)->exists($backup->path)) {
            $rawStored = Storage::disk($backup->disk)->get($backup->path);
            $bytes = $backup->is_encrypted ? $this->decryptBytes($rawStored) : $rawStored;
        } elseif ($backup->offsite_disk && $backup->offsite_path && Storage::disk($backup->offsite_disk)->exists($backup->offsite_path)) {
            $rawStored = Storage::disk($backup->offsite_disk)->get($backup->offsite_path);
            $encryptOffsite = str_ends_with($backup->offsite_path, '.enc');
            $bytes = $encryptOffsite ? $this->decryptBytes($rawStored) : $rawStored;
        } else {
            throw new RuntimeException("Berkas backup {$backup->filename} tidak ditemukan pada penyimpanan.");
        }

        if ($backup->checksum_sha256 !== null && ! hash_equals($backup->checksum_sha256, hash('sha256', $bytes))) {
            throw new RuntimeException("Checksum SHA-256 berkas {$backup->filename} tidak cocok.");
        }

        return $bytes;
    }

    public function pruneExpired(): int
    {
        $pruned = 0;

        BackupRecord::query()
            ->where('status', 'completed')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->get()
            ->each(function (BackupRecord $backup) use (&$pruned): void {
                if (Storage::disk($backup->disk)->exists($backup->path)) {
                    Storage::disk($backup->disk)->delete($backup->path);
                }
                if ($backup->offsite_disk && $backup->offsite_path && Storage::disk($backup->offsite_disk)->exists($backup->offsite_path)) {
                    Storage::disk($backup->offsite_disk)->delete($backup->offsite_path);
                }

                $backup->forceFill(['status' => 'pruned'])->save();
                $this->auditLogger->log('backups.pruned', $backup, newValues: ['filename' => $backup->filename, 'tier' => $backup->retention_tier]);
                $pruned++;
            });

        return $pruned;
    }

    public function dumpDatabaseSql(
        bool $includeSchema = true,
        bool $includeData = true,
        bool $includeIndexes = true,
        bool $includeForeignKeys = true,
        bool $includeTriggers = true,
        bool $includeRoutines = true,
    ): string {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $cliDump = $this->tryMysqldumpCli(
                $connection->getConfig(),
                $includeSchema,
                $includeData,
                $includeTriggers,
                $includeRoutines,
            );
            if ($cliDump !== null) {
                return $cliDump;
            }
        }

        return $this->pdoSqlDump(
            $connection->getPdo(),
            $driver,
            $includeSchema,
            $includeData,
            $includeIndexes,
            $includeForeignKeys,
            $includeTriggers,
        );
    }

    /**
     * @param  array<string, mixed>  $cfg
     */
    private function tryMysqldumpCli(array $cfg, bool $includeSchema, bool $includeData, bool $includeTriggers, bool $includeRoutines): ?string
    {
        $binary = (string) config('backup.mysqldump_binary', 'mysqldump');
        $defaultsFile = tempnam(sys_get_temp_dir(), 'udd_mycnf_');
        if ($defaultsFile === false) {
            return null;
        }

        $cnf = "[client]\n".
            'user="'.addslashes((string) ($cfg['username'] ?? ''))."\"\n".
            'password="'.addslashes((string) ($cfg['password'] ?? ''))."\"\n".
            'host="'.addslashes((string) ($cfg['host'] ?? '127.0.0.1'))."\"\n".
            'port='.(int) ($cfg['port'] ?? 3306)."\n";
        file_put_contents($defaultsFile, $cnf);
        @chmod($defaultsFile, 0600);

        $args = [
            $binary,
            "--defaults-extra-file={$defaultsFile}",
            '--single-transaction',
            '--hex-blob',
            '--default-character-set=utf8mb4',
        ];
        if (! $includeSchema) {
            $args[] = '--no-create-info';
        }
        if (! $includeData) {
            $args[] = '--no-data';
        }
        if ($includeTriggers) {
            $args[] = '--triggers';
        } else {
            $args[] = '--skip-triggers';
        }
        if ($includeRoutines) {
            $args[] = '--routines';
            $args[] = '--events';
        }
        $args[] = (string) ($cfg['database'] ?? '');

        try {
            $process = new Process($args);
            $process->setTimeout(120);
            $process->run();

            if ($process->isSuccessful() && trim($process->getOutput()) !== '') {
                return $process->getOutput();
            }
        } catch (\Throwable) {
            // Jatuh ke dump PDO murni bila biner mysqldump tidak tersedia di PATH lingkungan.
        } finally {
            @unlink($defaultsFile);
        }

        return null;
    }

    private function pdoSqlDump(
        PDO $pdo,
        string $driver,
        bool $includeSchema,
        bool $includeData,
        bool $includeIndexes,
        bool $includeForeignKeys,
        bool $includeTriggers,
    ): string {
        $lines = [
            '-- '.config('udd.name').' SQL Backup',
            '-- Generated at: '.now()->toIso8601String(),
            '-- Driver: '.$driver,
            '',
        ];

        if ($driver === 'sqlite') {
            if ($includeSchema) {
                $stmt = $pdo->query("SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'table' THEN 1 WHEN 'index' THEN 2 WHEN 'trigger' THEN 3 ELSE 4 END, name");
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    if ($row['type'] === 'index' && ! $includeIndexes) {
                        continue;
                    }
                    if ($row['type'] === 'trigger' && ! $includeTriggers) {
                        continue;
                    }
                    if ($row['type'] === 'table') {
                        $lines[] = "DROP TABLE IF EXISTS `{$row['name']}`;";
                    }
                    $lines[] = $row['sql'].';';
                }
                $lines[] = '';
            }

            if ($includeData) {
                $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($tables as $table) {
                    $lines = array_merge($lines, $this->dumpTableInserts($pdo, (string) $table));
                }
            }

            return implode("\n", $lines);
        }

        if ($includeForeignKeys) {
            $lines[] = 'SET FOREIGN_KEY_CHECKS=0;';
            $lines[] = '';
        }

        $tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM);
        foreach ($tables as $tableRow) {
            $table = (string) $tableRow[0];
            if ($includeSchema) {
                $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
                $lines[] = "DROP TABLE IF EXISTS `{$table}`;";
                $lines[] = ($create['Create Table'] ?? '').';';
                $lines[] = '';
            }
            if ($includeData) {
                $lines = array_merge($lines, $this->dumpTableInserts($pdo, $table));
            }
        }

        if ($includeTriggers) {
            $triggers = $pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($triggers as $trigger) {
                $name = $trigger['Trigger'] ?? null;
                if ($name) {
                    $createTrig = $pdo->query("SHOW CREATE TRIGGER `{$name}`")->fetch(PDO::FETCH_ASSOC);
                    if (! empty($createTrig['SQL Original Statement'])) {
                        $lines[] = $createTrig['SQL Original Statement'].';';
                    }
                }
            }
        }

        if ($includeForeignKeys) {
            $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<string>
     */
    private function dumpTableInserts(PDO $pdo, string $table): array
    {
        $rows = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return [];
        }

        $inserts = [];
        $columns = array_map(fn (string $col) => "`{$col}`", array_keys($rows[0]));
        $columnSql = implode(', ', $columns);

        foreach ($rows as $row) {
            $values = array_map(function ($val) use ($pdo) {
                if ($val === null) {
                    return 'NULL';
                }
                if (is_int($val) || is_float($val)) {
                    return (string) $val;
                }

                return $pdo->quote((string) $val);
            }, array_values($row));

            $inserts[] = "INSERT INTO `{$table}` ({$columnSql}) VALUES (".implode(', ', $values).');';
        }
        $inserts[] = '';

        return $inserts;
    }

    /**
     * @param  list<string>  $excludeTopDirs
     * @return list<string>
     */
    private function appendDirectoryToZip(ZipArchive $zip, string $rootDir, string $zipPrefix, array $excludeTopDirs): array
    {
        if (! is_dir($rootDir)) {
            return [];
        }

        $included = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($rootDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY,
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($rootDir) + 1));
            $topDir = explode('/', $relative, 2)[0];
            if (in_array($topDir, $excludeTopDirs, true)) {
                continue;
            }

            $zipPath = "{$zipPrefix}/{$relative}";
            $zip->addFile($file->getPathname(), $zipPath);
            $included[] = $zipPath;
        }

        return $included;
    }

    private function encryptBytes(string $bytes): string
    {
        return Crypt::encryptString(base64_encode($bytes));
    }

    private function decryptBytes(string $cipher): string
    {
        $decoded = base64_decode(Crypt::decryptString($cipher), true);
        if (! is_string($decoded)) {
            throw new RuntimeException('Gagal mendekripsi berkas backup.');
        }

        return $decoded;
    }

    private function resolveExpiry(string $tier, Carbon $from): ?Carbon
    {
        return match ($tier) {
            'daily' => $from->copy()->addDays(max(1, (int) config('udd.backup.daily_retention_days', 7))),
            'weekly' => $from->copy()->addWeeks(max(1, (int) config('udd.backup.weekly_retention_weeks', 4))),
            'monthly' => $from->copy()->addMonths(max(1, (int) config('udd.backup.monthly_retention_months', 6))),
            default => null,
        };
    }
}
