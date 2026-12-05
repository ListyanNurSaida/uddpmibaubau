<?php

namespace App\Http\Controllers\IdentityAccess;

use App\Http\Controllers\Controller;
use App\Http\Requests\IdentityAccess\RoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Access\AccessGrantGuard;
use App\Services\Access\PermissionCatalog;
use App\Services\Audit\AuditLogger;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected PermissionCatalog $catalog,
        protected AccessGrantGuard $grantGuard,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Role::class);

        $roles = TableQuery::fromRequest($request, sortable: ['name', 'created_at'], searchable: ['name', 'description'], defaultSort: 'name', defaultDirection: 'asc')
            ->apply(Role::query()->withCount(['users', 'permissions']));

        return Inertia::render('access/roles/index', [
            'roles' => $roles->through(fn (Role $role) => [
                ...$role->only(['id', 'name', 'description', 'is_super_admin', 'is_system', 'users_count', 'permissions_count']),
                'can_update' => $request->user()->can('update', $role) && ! $role->is_super_admin,
                'can_delete' => $request->user()->can('delete', $role) && ! $role->is_system,
            ]),
            'query' => $request->only(['search', 'sort', 'direction', 'per_page', 'page']),
            'can' => ['create' => $request->user()->can('create', Role::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Role::class);

        return Inertia::render('access/roles/form', [
            'role' => null,
            'matrix' => $this->catalog->matrix(),
            'actions' => $this->catalog->actions(),
        ]);
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $permissionIds = $this->permissionIds($request->validated('permissions', []));
        $this->grantGuard->ensureCanGrant($request->user(), permissionIds: $permissionIds, field: 'permissions');

        $role = DB::transaction(function () use ($request, $permissionIds): Role {
            $role = Role::query()->create([
                'name' => $request->validated('name'),
                'slug' => $this->uniqueSlug($request->validated('name')),
                'description' => $request->validated('description'),
            ]);
            $role->permissions()->sync($permissionIds);

            $this->auditLogger->log('roles.created', $role, newValues: [
                'name' => $role->name,
                'permissions' => $request->validated('permissions', []),
            ]);

            return $role;
        });

        return to_route('access.roles.index')->with('success', "Role {$role->name} berhasil dibuat.");
    }

    public function edit(Role $role): Response
    {
        $this->authorize('update', $role);
        abort_if($role->is_super_admin, 403, 'Role Super Administrator memiliki akses penuh dan tidak dapat diubah.');

        return Inertia::render('access/roles/form', [
            'role' => [
                ...$role->only(['id', 'name', 'description', 'is_system']),
                'permissions' => $role->permissions()->pluck('name'),
                'users_count' => $role->users()->count(),
            ],
            'matrix' => $this->catalog->matrix(),
            'actions' => $this->catalog->actions(),
        ]);
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        abort_if($role->is_super_admin, 403);

        $currentIds = $role->permissions()->pluck('permissions.id')->all();
        $permissionIds = $this->permissionIds($request->validated('permissions', []));
        $this->grantGuard->ensureCanGrant($request->user(), permissionIds: array_diff($permissionIds, $currentIds), field: 'permissions');

        DB::transaction(function () use ($request, $role, $permissionIds): void {
            $before = ['name' => $role->name, 'description' => $role->description, 'permissions' => $role->permissions()->orderBy('name')->pluck('name')->all()];

            $role->update($request->safe()->only(['name', 'description']));
            $role->permissions()->sync($permissionIds);

            $this->auditLogger->log('roles.updated', $role, $before, [
                'name' => $role->name,
                'description' => $role->description,
                'permissions' => $role->permissions()->orderBy('name')->pluck('name')->all(),
            ]);
        });

        return to_route('access.roles.index')->with('success', "Role {$role->name} berhasil diperbarui.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->authorize('delete', $role);
        abort_if($role->is_system || $role->is_super_admin, 403, 'Role bawaan sistem tidak dapat dihapus.');

        if ($role->users()->exists()) {
            return back()->with('error', 'Role masih dipakai pengguna. Pindahkan pengguna ke role lain terlebih dahulu.');
        }

        DB::transaction(function () use ($role): void {
            $this->auditLogger->log('roles.deleted', $role, oldValues: ['name' => $role->name, 'permissions' => $role->permissions()->pluck('name')->all()]);
            $role->delete();
        });

        return back()->with('success', 'Role berhasil dihapus.');
    }

    /**
     * @param  list<string>  $names
     * @return list<int>
     */
    protected function permissionIds(array $names): array
    {
        return Permission::query()->whereIn('name', $names)->pluck('id')->all();
    }

    protected function uniqueSlug(string $name): string
    {
        $slug = Str::slug($name);
        $candidate = $slug;
        $counter = 2;

        while (Role::query()->where('slug', $candidate)->exists()) {
            $candidate = "{$slug}-{$counter}";
            $counter++;
        }

        return $candidate;
    }
}
