<?php

namespace App\Console\Commands;

use App\Services\Access\PermissionCatalog;
use App\Services\Access\RoleTemplateInstaller;
use Illuminate\Console\Command;

class SyncPermissions extends Command
{
    /**
     * @var string
     */
    protected $signature = 'access:sync-permissions';

    /**
     * @var string
     */
    protected $description = 'Sinkronkan katalog permission (config/permissions.php) dan buat role bawaan yang belum ada';

    public function handle(PermissionCatalog $catalog, RoleTemplateInstaller $installer): int
    {
        $result = $catalog->sync();
        $roles = $installer->install();
        $installer->grantNewPermissions($result['created_names']);

        $this->components->info("Permission dibuat: {$result['created']}, dihapus: {$result['deleted']}.");

        if ($roles !== []) {
            $this->components->info('Role bawaan dibuat: '.implode(', ', $roles).'.');
        }

        return self::SUCCESS;
    }
}
