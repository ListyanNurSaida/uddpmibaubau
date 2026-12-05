<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\PermissionCatalog;

test('sync command creates catalog permissions and default role templates', function () {
    $this->artisan('access:sync-permissions')->assertSuccessful();

    expect(Permission::query()->pluck('name')->sort()->values()->all())
        ->toBe(collect(app(PermissionCatalog::class)->names())->sort()->values()->all())
        ->and(Role::query()->where('slug', 'super-administrator')->value('is_super_admin'))->toBeTrue()
        ->and(Role::query()->where('slug', 'admin-kepegawaian')->first()->permissions()->pluck('name'))->toContain('employees.delete', 'users.manage');
});

test('sync removes permissions that are no longer in the catalog and keeps edited roles', function () {
    $this->artisan('access:sync-permissions');
    $role = Role::query()->where('slug', 'petugas')->first();
    $role->permissions()->sync(Permission::query()->where('name', 'employees.view')->pluck('id'));

    Permission::query()->create(['name' => 'obsolete.view', 'resource' => 'obsolete', 'action' => 'view']);
    $this->artisan('access:sync-permissions');

    expect(Permission::query()->where('name', 'obsolete.view')->exists())->toBeFalse()
        ->and($role->fresh()->permissions()->pluck('name')->all())->toBe(['employees.view']);
});

test('effective permissions combine roles and direct permissions', function () {
    $this->artisan('access:sync-permissions');
    $role = Role::factory()->create();
    $role->permissions()->sync(Permission::query()->where('name', 'employees.view')->pluck('id'));

    $user = User::factory()->withPermissions('roles.view')->create();
    $user->roles()->attach($role);

    expect($user->fresh()->permissionNames())->toBe(['employees.view', 'roles.view'])
        ->and($user->fresh()->can('employees.view'))->toBeTrue()
        ->and($user->fresh()->can('employees.delete'))->toBeFalse();
});

test('database seeder creates the first super administrator once', function () {
    $this->seed();
    $this->seed();

    $superAdmins = User::query()->whereHas('roles', fn ($query) => $query->where('is_super_admin', true))->get();

    expect($superAdmins)->toHaveCount(1)
        ->and($superAdmins->first()->isSuperAdmin())->toBeTrue();
});

test('new catalog permissions are granted to default roles without restoring revoked ones', function () {
    $this->artisan('access:sync-permissions');
    $role = Role::query()->where('slug', 'petugas')->first();
    $role->permissions()->detach(Permission::query()->where('name', 'dashboard.view')->value('id'));

    Permission::query()->where('name', 'attendance-self.create')->delete();
    $this->artisan('access:sync-permissions');

    expect($role->fresh()->permissions()->pluck('name')->all())->toBe(['attendance-self.create']);
});
