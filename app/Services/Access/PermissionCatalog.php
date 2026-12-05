<?php

namespace App\Services\Access;

use App\Models\Permission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Membaca katalog permission dari config/permissions.php dan
 * menyinkronkannya ke tabel permissions.
 */
class PermissionCatalog
{
    /**
     * @return array<string, string>
     */
    public function actions(): array
    {
        return config('permissions.actions', []);
    }

    /**
     * @return array<string, array{label: string, group: string, actions: list<string>}>
     */
    public function resources(): array
    {
        return config('permissions.resources', []);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $names = [];

        foreach ($this->resources() as $resource => $definition) {
            foreach ($definition['actions'] as $action) {
                $names[] = "{$resource}.{$action}";
            }
        }

        return $names;
    }

    public function exists(string $permission): bool
    {
        return in_array($permission, $this->names(), true);
    }

    /**
     * Struktur untuk matriks hak akses di UI.
     *
     * @return list<array{group: string, resources: list<array{key: string, label: string, actions: list<string>}>}>
     */
    public function matrix(): array
    {
        return collect($this->resources())
            ->map(fn (array $definition, string $key) => ['key' => $key, 'label' => $definition['label'], 'group' => $definition['group'], 'actions' => $definition['actions']])
            ->groupBy('group')
            ->map(fn (Collection $items, string $group) => [
                'group' => $group,
                'resources' => $items->map(fn (array $item) => ['key' => $item['key'], 'label' => $item['label'], 'actions' => $item['actions']])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Buat permission baru dan hapus permission yang tidak lagi ada di katalog.
     *
     * @return array{created: int, deleted: int, created_names: list<string>}
     */
    public function sync(): array
    {
        return DB::transaction(function (): array {
            $names = $this->names();
            $existing = Permission::query()->pluck('name')->all();

            $toCreate = array_values(array_diff($names, $existing));

            foreach ($toCreate as $name) {
                [$resource, $action] = explode('.', $name, 2);
                Permission::query()->create(['name' => $name, 'resource' => $resource, 'action' => $action]);
            }

            $deleted = Permission::query()->whereNotIn('name', $names)->delete();

            return ['created' => count($toCreate), 'deleted' => $deleted, 'created_names' => $toCreate];
        });
    }
}
