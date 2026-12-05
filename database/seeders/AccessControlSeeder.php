<?php

namespace Database\Seeders;

use App\Services\Access\PermissionCatalog;
use App\Services\Access\RoleTemplateInstaller;
use Illuminate\Database\Seeder;

class AccessControlSeeder extends Seeder
{
    /**
     * Sinkronkan permission dan buat role bawaan (aman dijalankan berulang).
     */
    public function run(PermissionCatalog $catalog, RoleTemplateInstaller $installer): void
    {
        $result = $catalog->sync();
        $installer->install();
        $installer->grantNewPermissions($result['created_names']);
    }
}
