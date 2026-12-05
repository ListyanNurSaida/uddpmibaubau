<?php

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmploymentStatus;
use App\Models\Position;
use App\Models\User;
use App\Models\WorkUnit;

beforeEach(function () {
    $this->admin = User::factory()
        ->withPermissions('employees.view', 'employees.create', 'employees.update', 'employees.delete', 'employee-mutations.view', 'employee-mutations.create')
        ->create();
});

function employeePayload(array $overrides = []): array
{
    return [
        'employee_number' => 'PG-0001',
        'name' => 'Wa Ode Sitti',
        'gender' => 'P',
        'phone' => '0812 3456 7890',
        'email' => 'sitti@example.test',
        'work_unit_id' => WorkUnit::factory()->create()->id,
        'position_id' => Position::factory()->create()->id,
        'employment_status_id' => EmploymentStatus::factory()->create()->id,
        'is_active' => true,
        ...$overrides,
    ];
}

test('employees can be created and the action is audited', function () {
    $response = $this->actingAs($this->admin)->post(route('employees.store'), employeePayload());

    $employee = Employee::query()->sole();
    $response->assertRedirect(route('employees.show', $employee));

    expect($employee->name)->toBe('Wa Ode Sitti')
        ->and(AuditLog::query()->where('event', 'employees.created')->where('auditable_id', $employee->id)->exists())->toBeTrue();
});

test('employee number and email must be unique', function () {
    Employee::factory()->create(['employee_number' => 'PG-0001', 'email' => 'sitti@example.test']);

    $this->actingAs($this->admin)
        ->post(route('employees.store'), employeePayload())
        ->assertSessionHasErrors(['employee_number', 'email']);
});

test('inactive master data cannot be chosen for a new employee', function () {
    $this->actingAs($this->admin)
        ->post(route('employees.store'), employeePayload(['work_unit_id' => WorkUnit::factory()->create(['is_active' => false])->id]))
        ->assertSessionHasErrors('work_unit_id');
});

test('work unit and position can only change through a mutation', function () {
    $employee = Employee::factory()->create();

    $this->actingAs($this->admin)
        ->put(route('employees.update', $employee), [
            ...$employee->only(['employee_number', 'name', 'employment_status_id']),
            'work_unit_id' => WorkUnit::factory()->create()->id,
        ])
        ->assertSessionHasErrors('work_unit_id');
});

test('updates record before and after values in the audit log', function () {
    $employee = Employee::factory()->create(['name' => 'Nama Lama']);

    $this->actingAs($this->admin)
        ->put(route('employees.update', $employee), [
            ...$employee->only(['employee_number', 'employment_status_id']),
            'name' => 'Nama Baru',
        ])
        ->assertSessionHasNoErrors();

    $log = AuditLog::query()->where('event', 'employees.updated')->sole();
    expect($log->old_values['name'])->toBe('Nama Lama')->and($log->new_values['name'])->toBe('Nama Baru');
});

test('mutations update the employee and keep a history', function () {
    $employee = Employee::factory()->create();
    $oldUnit = $employee->work_unit_id;
    $newUnit = WorkUnit::factory()->create();

    $this->actingAs($this->admin)
        ->post(route('employees.mutations.store', $employee), [
            'work_unit_id' => $newUnit->id,
            'position_id' => $employee->position_id,
            'effective_date' => '2026-12-01',
            'decree_number' => 'SK/01/2026',
            'reason' => 'Rotasi tugas',
        ])
        ->assertSessionHasNoErrors();

    $mutation = $employee->mutations()->sole();

    expect($employee->fresh()->work_unit_id)->toBe($newUnit->id)
        ->and($mutation->from_work_unit_id)->toBe($oldUnit)
        ->and($mutation->to_work_unit_id)->toBe($newUnit->id)
        ->and($mutation->created_by)->toBe($this->admin->id);
});

test('a mutation must change the work unit or position', function () {
    $employee = Employee::factory()->create();

    $this->actingAs($this->admin)
        ->post(route('employees.mutations.store', $employee), [
            'work_unit_id' => $employee->work_unit_id,
            'position_id' => $employee->position_id,
            'effective_date' => '2026-12-01',
            'reason' => 'Tidak berubah',
        ])
        ->assertSessionHasErrors('work_unit_id');
});

test('employees with an active login account cannot be deleted', function () {
    $employee = Employee::factory()->withUser()->create();

    $this->actingAs($this->admin)->delete(route('employees.destroy', $employee))->assertSessionHas('error');

    expect($employee->fresh()->trashed())->toBeFalse();
});

test('employees without an active account are archived on delete', function () {
    $employee = Employee::factory()->create();

    $this->actingAs($this->admin)->delete(route('employees.destroy', $employee))->assertRedirect(route('employees.index'));

    expect($employee->fresh()->trashed())->toBeTrue();
});

test('employee list supports search and filters on the server', function () {
    $unit = WorkUnit::factory()->create();
    Employee::factory()->create(['name' => 'La Ode Andi', 'work_unit_id' => $unit->id]);
    Employee::factory()->create(['name' => 'Wa Ode Budi']);

    $this->actingAs($this->admin)
        ->get(route('employees.index', ['search' => 'Andi', 'work_unit_id' => $unit->id]))
        ->assertInertia(fn ($page) => $page->component('employees/index')->where('employees.total', 1)->where('employees.data.0.name', 'La Ode Andi'));
});

test('master data in use cannot be deleted', function () {
    $admin = User::factory()->withPermissions('employee-masters.view', 'employee-masters.delete')->create();
    $employee = Employee::factory()->create();

    $this->actingAs($admin)
        ->delete(route('employees.masters.destroy', ['work-units', $employee->work_unit_id]))
        ->assertSessionHas('error');

    expect(WorkUnit::query()->find($employee->work_unit_id))->not->toBeNull();
});

test('master data can be created and must have a unique name', function () {
    $admin = User::factory()->withPermissions('employee-masters.create')->create();

    $this->actingAs($admin)->post(route('employees.masters.store', 'positions'), ['name' => 'Kepala Seksi', 'is_active' => true])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('employees.masters.store', 'positions'), ['name' => 'Kepala Seksi'])->assertSessionHasErrors('name');

    expect(Position::query()->where('name', 'Kepala Seksi')->count())->toBe(1);
});

test('renaming an employee also renames the linked login account', function () {
    $employee = Employee::factory()->withUser()->create();

    $this->actingAs($this->admin)
        ->put(route('employees.update', $employee), [...$employee->only(['employee_number', 'employment_status_id']), 'name' => 'Nama Resmi Baru'])
        ->assertSessionHasNoErrors();

    expect($employee->user->fresh()->name)->toBe('Nama Resmi Baru');
});
