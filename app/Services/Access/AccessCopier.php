<?php

namespace App\Services\Access;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Menyalin hak akses (role + permission langsung) dari satu pengguna atau
 * satu role ke banyak pengguna, dengan mode replace atau merge.
 */
class AccessCopier
{
    public const MODE_REPLACE = 'replace';

    public const MODE_MERGE = 'merge';

    public function __construct(
        protected AuditLogger $auditLogger,
        protected AccessGrantGuard $grantGuard,
    ) {}

    /**
     * @return array{roles: list<int>, permissions: list<int>}
     */
    public function sourceAccess(string $sourceType, int $sourceId): array
    {
        return match ($sourceType) {
            'user' => (function () use ($sourceId): array {
                $user = User::query()->with(['roles:id', 'permissions:id'])->findOrFail($sourceId);

                return ['roles' => $user->roles->modelKeys(), 'permissions' => $user->permissions->modelKeys()];
            })(),
            'role' => ['roles' => [Role::query()->findOrFail($sourceId)->getKey()], 'permissions' => []],
            default => throw new InvalidArgumentException("Sumber hak akses tidak dikenal: {$sourceType}"),
        };
    }

    /**
     * Hitung perubahan tanpa menyimpan apa pun.
     *
     * @param  list<int>  $targetUserIds
     * @return list<array{user_id: int, name: string, email: string, before: array{roles: list<string>, permissions: list<string>}, after: array{roles: list<string>, permissions: list<string>}, added: list<string>, removed: list<string>}>
     */
    public function preview(string $sourceType, int $sourceId, array $targetUserIds, string $mode): array
    {
        $source = $this->sourceAccess($sourceType, $sourceId);

        return User::query()
            ->with(['roles.permissions:id,name', 'permissions:id,name'])
            ->whereKey($targetUserIds)
            ->orderBy('name')
            ->get()
            ->map(function (User $target) use ($source, $mode): array {
                $after = $this->resolveAfter($target, $source, $mode);

                $beforeEffective = $this->effectivePermissions($target->roles->modelKeys(), $target->permissions->modelKeys());
                $afterEffective = $this->effectivePermissions($after['roles'], $after['permissions']);

                return [
                    'user_id' => $target->id,
                    'name' => $target->name,
                    'email' => $target->email,
                    'before' => $this->describe($target->roles->modelKeys(), $target->permissions->modelKeys()),
                    'after' => $this->describe($after['roles'], $after['permissions']),
                    'added' => $afterEffective->diff($beforeEffective)->values()->all(),
                    'removed' => $beforeEffective->diff($afterEffective)->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $targetUserIds
     */
    public function apply(User $actor, string $sourceType, int $sourceId, array $targetUserIds, string $mode, ?string $reason = null): int
    {
        $source = $this->sourceAccess($sourceType, $sourceId);
        $this->grantGuard->ensureCanGrant($actor, $source['roles'], $source['permissions'], 'source_id');

        return DB::transaction(function () use ($actor, $source, $sourceType, $sourceId, $targetUserIds, $mode, $reason): int {
            $targets = User::query()->with(['roles', 'permissions'])->whereKey($targetUserIds)->lockForUpdate()->get();

            foreach ($targets as $target) {
                $after = $this->resolveAfter($target, $source, $mode);
                $willBeSuperAdmin = Role::query()->whereKey($after['roles'])->where('is_super_admin', true)->exists();
                $this->grantGuard->ensureSuperAdminRemains($target, $willBeSuperAdmin, field: 'target_ids');

                $before = $this->describe($target->roles->modelKeys(), $target->permissions->modelKeys());

                $target->roles()->sync($after['roles']);
                $target->permissions()->sync($after['permissions']);
                $target->flushPermissionCache();

                $this->auditLogger->log(
                    'access.copied',
                    $target,
                    oldValues: $before,
                    newValues: $this->describe($after['roles'], $after['permissions']),
                    metadata: ['mode' => $mode, 'source_type' => $sourceType, 'source_id' => $sourceId, 'actor_id' => $actor->id],
                    reason: $reason,
                );
            }

            return $targets->count();
        });
    }

    /**
     * @param  array{roles: list<int>, permissions: list<int>}  $source
     * @return array{roles: list<int>, permissions: list<int>}
     */
    protected function resolveAfter(User $target, array $source, string $mode): array
    {
        if ($mode === self::MODE_REPLACE) {
            return $source;
        }

        if ($mode !== self::MODE_MERGE) {
            throw new InvalidArgumentException("Mode salin tidak dikenal: {$mode}");
        }

        return [
            'roles' => collect($target->roles->modelKeys())->merge($source['roles'])->unique()->values()->all(),
            'permissions' => collect($target->permissions->modelKeys())->merge($source['permissions'])->unique()->values()->all(),
        ];
    }

    /**
     * @param  list<int>  $roleIds
     * @param  list<int>  $permissionIds
     * @return Collection<int, string>
     */
    protected function effectivePermissions(array $roleIds, array $permissionIds): Collection
    {
        $roles = Role::query()->with('permissions:id,name')->whereKey($roleIds)->get();

        if ($roles->contains('is_super_admin', true)) {
            return collect(['* (Super Administrator)']);
        }

        return $roles->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->merge(Permission::query()->whereKey($permissionIds)->pluck('name'))
            ->unique()
            ->sort()
            ->values();
    }

    /**
     * @param  list<int>  $roleIds
     * @param  list<int>  $permissionIds
     * @return array{roles: list<string>, permissions: list<string>}
     */
    protected function describe(array $roleIds, array $permissionIds): array
    {
        return [
            'roles' => Role::query()->whereKey($roleIds)->orderBy('name')->pluck('name')->all(),
            'permissions' => Permission::query()->whereKey($permissionIds)->orderBy('name')->pluck('name')->all(),
        ];
    }
}
