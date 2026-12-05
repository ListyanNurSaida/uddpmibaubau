<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
});

test('a role can be created with permissions the actor owns', function () {
    $admin = User::factory()->withPermissions('roles.view', 'roles.create', 'employees.view')->create();

    $this->actingAs($admin)
        ->post(route('access.roles.store'), ['name' => 'Petugas Front Office', 'permissions' => ['employees.view']])
        ->assertRedirect(route('access.roles.index'));

    $role = Role::query()->where('name', 'Petugas Front Office')->sole();

    expect($role->slug)->toBe('petugas-front-office')
        ->and($role->permissions()->pluck('name')->all())->toBe(['employees.view'])
        ->and(AuditLog::query()->where('event', 'roles.created')->exists())->toBeTrue();
});

test('a role cannot include permissions the actor does not own', function () {
    $admin = User::factory()->withPermissions('roles.create')->create();

    $this->actingAs($admin)
        ->post(route('access.roles.store'), ['name' => 'Role Liar', 'permissions' => ['access.manage']])
        ->assertSessionHasErrors('permissions');

    expect(Role::query()->where('name', 'Role Liar')->exists())->toBeFalse();
});

test('role updates keep a before and after audit trail', function () {
    $admin = User::factory()->superAdmin()->create();
    $role = Role::factory()->create(['name' => 'Lama']);

    $this->actingAs($admin)
        ->put(route('access.roles.update', $role), ['name' => 'Baru', 'permissions' => ['employees.view', 'employees.export']])
        ->assertSessionHasNoErrors();

    $log = AuditLog::query()->where('event', 'roles.updated')->sole();

    expect($log->old_values)->toMatchArray(['name' => 'Lama', 'permissions' => []])
        ->and($log->new_values)->toMatchArray(['name' => 'Baru', 'permissions' => ['employees.export', 'employees.view']]);
});

test('the super administrator role cannot be edited', function () {
    $role = Role::query()->where('is_super_admin', true)->first();

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('access.roles.edit', $role))
        ->assertForbidden();
});

test('system roles and roles in use cannot be deleted', function () {
    $admin = User::factory()->superAdmin()->create();
    $systemRole = Role::query()->where('slug', 'petugas')->first();
    $usedRole = Role::factory()->create();
    $usedRole->users()->attach(User::factory()->create());

    $this->actingAs($admin)->delete(route('access.roles.destroy', $systemRole))->assertForbidden();
    $this->actingAs($admin)->delete(route('access.roles.destroy', $usedRole))->assertSessionHas('error');

    expect($systemRole->fresh())->not->toBeNull()->and($usedRole->fresh())->not->toBeNull();
});
