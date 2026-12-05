<?php

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
    $this->actor = User::factory()->superAdmin()->create();

    $this->viewerRole = Role::factory()->create(['name' => 'Viewer']);
    $this->viewerRole->permissions()->sync(Permission::query()->where('name', 'employees.view')->pluck('id'));

    $this->sourceUser = User::factory()->withPermissions('employees.export')->create();
    $this->sourceUser->roles()->attach($this->viewerRole);

    $this->targetUser = User::factory()->withPermissions('roles.view')->create();
});

function copyPayload(array $overrides = []): array
{
    return [
        'source_type' => 'user',
        'source_id' => test()->sourceUser->id,
        'target_ids' => [test()->targetUser->id],
        'mode' => 'merge',
        'reason' => 'Penyesuaian tugas',
        ...$overrides,
    ];
}

test('preview shows the changes without saving anything', function () {
    $this->actingAs($this->actor)
        ->post(route('access.copy.preview'), copyPayload(['mode' => 'replace']))
        ->assertInertia(fn ($page) => $page
            ->component('access/copy')
            ->where('preview.0.added', ['employees.export', 'employees.view'])
            ->where('preview.0.removed', ['roles.view']));

    expect($this->targetUser->fresh()->permissionNames())->toBe(['roles.view']);
});

test('merge mode keeps existing access and adds the source access', function () {
    $this->actingAs($this->actor)->post(route('access.copy.store'), copyPayload())->assertSessionHas('success');

    expect($this->targetUser->fresh()->permissionNames())->toBe(['employees.export', 'employees.view', 'roles.view']);
});

test('replace mode makes target access identical to the source and is audited', function () {
    $this->actingAs($this->actor)->post(route('access.copy.store'), copyPayload(['mode' => 'replace']))->assertSessionHas('success');

    $log = AuditLog::query()->where('event', 'access.copied')->sole();

    expect($this->targetUser->fresh()->permissionNames())->toBe(['employees.export', 'employees.view'])
        ->and($log->auditable_id)->toBe($this->targetUser->id)
        ->and($log->old_values)->toBe(['roles' => [], 'permissions' => ['roles.view']])
        ->and($log->new_values)->toBe(['roles' => ['Viewer'], 'permissions' => ['employees.export']])
        ->and($log->metadata['mode'])->toBe('replace');
});

test('access can be copied from a role template to many users', function () {
    $others = User::factory()->count(3)->create();

    $this->actingAs($this->actor)
        ->post(route('access.copy.store'), copyPayload(['source_type' => 'role', 'source_id' => $this->viewerRole->id, 'target_ids' => $others->modelKeys()]))
        ->assertSessionHas('success');

    $others->each(fn (User $user) => expect($user->fresh()->roles->pluck('id')->all())->toBe([$this->viewerRole->id]));
});

test('the source user cannot be a target', function () {
    $this->actingAs($this->actor)
        ->post(route('access.copy.preview'), copyPayload(['target_ids' => [$this->sourceUser->id]]))
        ->assertSessionHasErrors('target_ids.0');
});

test('users cannot copy access they do not own', function () {
    $actor = User::factory()->withPermissions('access.manage')->create();

    $this->actingAs($actor)->post(route('access.copy.store'), copyPayload())->assertSessionHasErrors('source_id');

    expect($this->targetUser->fresh()->permissionNames())->toBe(['roles.view']);
});
