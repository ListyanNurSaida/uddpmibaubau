<?php

namespace App\Services\Access;

use App\Models\Permission;
use App\Models\Role;

/**
 * Membuat role bawaan dari config/permissions.php (role_templates).
 * Role yang sudah ada tidak ditimpa agar perubahan admin tetap terjaga.
 */
class RoleTemplateInstaller
{
    public function __construct(protected PermissionCatalog $catalog) {}

    /**
     * @return list<string> slug role yang baru dibuat
     */
    public function install(): array
    {
        $created = [];

        foreach (config('permissions.role_templates', []) as $slug => $template) {
            if (Role::query()->where('slug', $slug)->exists()) {
                continue;
            }

            $role = Role::query()->create([
                'slug' => $slug,
                'name' => $template['name'],
                'description' => $template['description'] ?? null,
                'is_super_admin' => $template['is_super_admin'] ?? false,
                'is_system' => true,
            ]);

            $role->permissions()->sync($this->resolvePermissionIds($template['permissions'] ?? []));
            $created[] = $slug;
        }

        return $created;
    }

    /**
     * Permission yang baru ditambahkan ke katalog diberikan ke role bawaan
     * sesuai template. Permission lama yang sengaja dicabut admin tidak
     * dikembalikan.
     *
     * @param  list<string>  $newPermissionNames
     */
    public function grantNewPermissions(array $newPermissionNames): void
    {
        if ($newPermissionNames === []) {
            return;
        }

        foreach (config('permissions.role_templates', []) as $slug => $template) {
            $role = Role::query()->where('slug', $slug)->where('is_system', true)->first();

            if ($role === null || ($template['is_super_admin'] ?? false)) {
                continue;
            }

            $templateIds = $this->resolvePermissionIds($template['permissions'] ?? []);
            $newIds = Permission::query()->whereIn('name', $newPermissionNames)->whereKey($templateIds)->pluck('id');

            $role->permissions()->syncWithoutDetaching($newIds);
        }
    }

    /**
     * @param  array<string, list<string>|string>  $definition
     * @return list<int>
     */
    protected function resolvePermissionIds(array $definition): array
    {
        $resources = $this->catalog->resources();
        $names = [];

        foreach ($definition as $resource => $actions) {
            $actions = $actions === '*' ? ($resources[$resource]['actions'] ?? []) : $actions;

            foreach ($actions as $action) {
                $names[] = "{$resource}.{$action}";
            }
        }

        return Permission::query()->whereIn('name', $names)->pluck('id')->all();
    }
}
