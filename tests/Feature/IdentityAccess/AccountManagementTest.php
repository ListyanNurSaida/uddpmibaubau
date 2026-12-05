<?php

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
    config(['session.driver' => 'database']);
    $this->manager = User::factory()->withPermissions('dashboard.view', 'attendance-self.create', 'employees.view', 'users.view', 'users.create', 'users.update', 'users.manage')->create();
});

test('an account can be created for an employee', function () {
    $employee = Employee::factory()->create();
    $role = Role::query()->where('slug', 'petugas')->first();

    $this->actingAs($this->manager)
        ->post(route('employees.account.store', $employee), [
            'email' => 'pegawai@example.test',
            'password' => 'RahasiaKuat123',
            'password_confirmation' => 'RahasiaKuat123',
            'roles' => [$role->id],
        ])
        ->assertSessionHasNoErrors();

    $user = $employee->fresh()->user;

    expect($user->email)->toBe('pegawai@example.test')
        ->and($user->roles->pluck('slug')->all())->toBe(['petugas'])
        ->and(AuditLog::query()->where('event', 'users.created')->exists())->toBeTrue();
});

test('weak passwords are rejected when creating an account', function () {
    $this->actingAs($this->manager)
        ->post(route('employees.account.store', Employee::factory()->create()), [
            'email' => 'pegawai@example.test',
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ])
        ->assertSessionHasErrors('password');
});

test('deactivating an account requires a reason, ends sessions and is audited', function () {
    $employee = Employee::factory()->withUser()->create();
    DB::table('sessions')->insert(['id' => 'sesi-1', 'user_id' => $employee->user_id, 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->actingAs($this->manager)->post(route('employees.account.deactivate', $employee))->assertSessionHasErrors('reason');

    $this->actingAs($this->manager)
        ->post(route('employees.account.deactivate', $employee), ['reason' => 'Pensiun'])
        ->assertSessionHasNoErrors();

    $user = $employee->user->fresh();

    expect($user->is_active)->toBeFalse()
        ->and($user->deactivation_reason)->toBe('Pensiun')
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'users.deactivated')->value('reason'))->toBe('Pensiun');
});

test('users cannot deactivate their own account', function () {
    $employee = Employee::factory()->create(['user_id' => $this->manager->id]);

    $this->actingAs($this->manager)
        ->post(route('employees.account.deactivate', $employee), ['reason' => 'Uji'])
        ->assertSessionHasErrors('reason');

    expect($this->manager->fresh()->is_active)->toBeTrue();
});

test('the last active super administrator cannot be deactivated', function () {
    $onlySuperAdmin = Employee::factory()->create(['user_id' => User::factory()->superAdmin()->create()->id]);

    $this->actingAs($this->manager)
        ->post(route('employees.account.deactivate', $onlySuperAdmin), ['reason' => 'Uji'])
        ->assertSessionHasErrors('reason');

    User::factory()->superAdmin()->create();

    $this->actingAs($this->manager)
        ->post(route('employees.account.deactivate', $onlySuperAdmin), ['reason' => 'Uji'])
        ->assertSessionHasNoErrors();
});

test('force logout ends every session of the user', function () {
    $employee = Employee::factory()->withUser()->create();
    DB::table('sessions')->insert([
        ['id' => 'a', 'user_id' => $employee->user_id, 'payload' => '', 'last_activity' => now()->timestamp],
        ['id' => 'b', 'user_id' => $employee->user_id, 'payload' => '', 'last_activity' => now()->timestamp],
    ]);
    $oldToken = $employee->user->remember_token;

    $this->actingAs($this->manager)->post(route('employees.account.force-logout', $employee))->assertSessionHas('success');

    expect(DB::table('sessions')->where('user_id', $employee->user_id)->count())->toBe(0)
        ->and($employee->user->fresh()->remember_token)->not->toBe($oldToken)
        ->and(AuditLog::query()->where('event', 'users.force_logout')->exists())->toBeTrue();
});

test('access can be updated with before and after audit', function () {
    $employee = Employee::factory()->withUser()->create();
    $role = Role::query()->where('slug', 'petugas')->first();
    $this->actingAs($this->manager)
        ->put(route('employees.account.access', $employee), ['roles' => [$role->id], 'permissions' => ['employees.view']])
        ->assertSessionHasNoErrors();

    $log = AuditLog::query()->where('event', 'users.access_updated')->sole();

    expect($employee->user->fresh()->permissionNames())->toBe(['attendance-self.create', 'dashboard.view', 'employees.view'])
        ->and($log->old_values)->toBe(['roles' => [], 'permissions' => []])
        ->and($log->new_values)->toBe(['roles' => ['Petugas'], 'permissions' => ['employees.view']]);
});

test('users cannot grant permissions they do not have', function () {
    $employee = Employee::factory()->withUser()->create();

    $this->actingAs($this->manager)
        ->put(route('employees.account.access', $employee), ['permissions' => ['roles.delete']])
        ->assertSessionHasErrors('roles');

    expect($employee->user->fresh()->permissionNames())->toBe([]);
});

test('only super administrators can assign the super administrator role', function () {
    $employee = Employee::factory()->withUser()->create();
    $superRole = Role::query()->where('is_super_admin', true)->first();

    $this->actingAs($this->manager)
        ->put(route('employees.account.access', $employee), ['roles' => [$superRole->id]])
        ->assertSessionHasErrors('roles');

    $this->actingAs(User::factory()->superAdmin()->create())
        ->put(route('employees.account.access', $employee), ['roles' => [$superRole->id]])
        ->assertSessionHasNoErrors();

    expect($employee->user->fresh()->isSuperAdmin())->toBeTrue();
});
