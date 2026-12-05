<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class RunScheduledBackup extends Command
{
    protected $signature = 'backup:run {--tier=daily : Retention tier (daily|weekly|monthly)} {--media : Also run separate media backup} {--force : Ignore auto_enabled config flag}';

    protected $description = 'Jalankan backup database otomatis terjadwal, backup media terpisah, dan pemangkasan retensi';

    public function handle(BackupService $backups): int
    {
        if (! $this->option('force') && ! config('udd.backup.auto_enabled', true)) {
            $this->info('Backup otomatis dinonaktifkan di pengaturan.');

            return self::SUCCESS;
        }

        $tier = (string) $this->option('tier');
        $format = config('udd.backup.compress', true) ? 'sql.gz' : 'sql';

        $db = $backups->createDatabaseBackup([
            'format' => $format,
            'trigger_type' => 'scheduled',
            'retention_tier' => $tier,
        ]);

        $this->info("Backup DB selesai: {$db->filename} (SHA-256: {$db->checksum_sha256})");

        if ($this->option('media') || config('udd.backup.include_media', true)) {
            $media = $backups->createMediaBackup([
                'trigger_type' => 'scheduled',
                'retention_tier' => $tier,
            ]);
            $this->info("Backup Media selesai: {$media->filename}");
        }

        $pruned = $backups->pruneExpired();
        if ($pruned > 0) {
            $this->info("Retensi membersihkan {$pruned} backup kedaluwarsa.");
        }

        return self::SUCCESS;
    }
}
