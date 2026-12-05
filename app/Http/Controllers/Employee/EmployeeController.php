<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\EmployeeRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmploymentStatus;
use App\Models\Position;
use App\Models\Role;
use App\Models\WorkLocation;
use App\Models\WorkShift;
use App\Models\WorkUnit;
use App\Services\Access\PermissionCatalog;
use App\Services\Audit\AuditLogger;
use App\Services\Reporting\TabularExporter;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Employee::class);

        $filters = $request->only(['work_unit_id', 'position_id', 'employment_status_id', 'status']);

        $query = Employee::query()
            ->select('employees.*')
            ->with(['workUnit:id,name', 'position:id,name', 'employmentStatus:id,name', 'user:id,is_active,last_login_at'])
            ->when($filters['work_unit_id'] ?? null, fn ($query, $value) => $query->where('work_unit_id', $value))
            ->when($filters['position_id'] ?? null, fn ($query, $value) => $query->where('position_id', $value))
            ->when($filters['employment_status_id'] ?? null, fn ($query, $value) => $query->where('employment_status_id', $value))
            ->when(($filters['status'] ?? null) === 'active', fn ($query) => $query->where('is_active', true))
            ->when(($filters['status'] ?? null) === 'inactive', fn ($query) => $query->where('is_active', false));

        $employees = TableQuery::fromRequest(
            $request,
            sortable: ['employee_number', 'name', 'joined_at', 'created_at'],
            searchable: ['employee_number', 'name', 'email'],
            defaultSort: 'name',
            defaultDirection: 'asc',
        )->apply($query);

        return Inertia::render('employees/index', [
            'employees' => $employees->through(fn (Employee $employee) => [
                'id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'name' => $employee->name,
                'work_unit' => $employee->workUnit?->name,
                'position' => $employee->position?->name,
                'employment_status' => $employee->employmentStatus?->name,
                'is_active' => $employee->is_active,
                'has_account' => $employee->user_id !== null,
                'account_active' => $employee->user?->is_active,
            ]),
            'query' => $request->only(['search', 'sort', 'direction', 'per_page', 'page', ...array_keys($filters)]),
            'options' => $this->formOptions(),
        ]);
    }

    public function export(Request $request, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('employees.export');

        $filters = $request->only(['work_unit_id', 'position_id', 'employment_status_id', 'status', 'search']);
        $search = $request->filled('search') ? mb_substr(trim($request->string('search')->toString()), 0, 100) : null;

        $rows = Employee::query()
            ->with(['workUnit:id,name', 'position:id,name', 'employmentStatus:id,name'])
            ->when($filters['work_unit_id'] ?? null, fn ($query, $value) => $query->where('work_unit_id', $value))
            ->when($filters['position_id'] ?? null, fn ($query, $value) => $query->where('position_id', $value))
            ->when($filters['employment_status_id'] ?? null, fn ($query, $value) => $query->where('employment_status_id', $value))
            ->when(($filters['status'] ?? null) === 'active', fn ($query) => $query->where('is_active', true))
            ->when(($filters['status'] ?? null) === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($search !== null, function ($query) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($sub) => $sub->where('employee_number', 'like', $term)->orWhere('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->orderBy('name')
            ->get()
            ->map(fn (Employee $employee) => [
                $employee->employee_number,
                $employee->name,
                $employee->workUnit?->name ?? '-',
                $employee->position?->name ?? '-',
                $employee->employmentStatus?->name ?? '-',
                $employee->email ?? '-',
                $employee->is_active ? 'Aktif' : 'Nonaktif',
            ]);

        $format = $exporter->resolveFormat($request, 'xlsx');
        $this->auditLogger->log('employees.exported', metadata: ['format' => $format, 'rows' => $rows->count(), 'filters' => $filters]);

        return $exporter->stream(
            format: $format,
            filenameBase: 'data-pegawai',
            title: 'Data Pegawai UDD',
            headers: ['No. Pegawai', 'Nama', 'Unit Kerja', 'Jabatan', 'Status Pegawai', 'Email', 'Status'],
            rows: $rows,
        );
    }

    public function create(): Response
    {
        $this->authorize('create', Employee::class);

        return Inertia::render('employees/form', [
            'employee' => null,
            'options' => $this->formOptions(),
        ]);
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        $employee = DB::transaction(function () use ($request): Employee {
            $employee = Employee::query()->create($request->validated());
            $this->auditLogger->log('employees.created', $employee, newValues: $employee->only(['employee_number', 'name', 'work_unit_id', 'position_id', 'employment_status_id']));

            return $employee;
        });

        return to_route('employees.show', $employee)->with('success', 'Data pegawai berhasil ditambahkan.');
    }

    public function show(Request $request, Employee $employee, PermissionCatalog $catalog): Response
    {
        $this->authorize('view', $employee);

        $employee->load([
            'workUnit:id,name', 'position:id,name', 'employmentStatus:id,name', 'supervisor:id,name,employee_number', 'workLocation:id,name', 'workShift:id,name,start_time,end_time',
            'user.roles:id,name', 'user.permissions:id,name',
            'mutations.fromWorkUnit:id,name', 'mutations.toWorkUnit:id,name',
            'mutations.fromPosition:id,name', 'mutations.toPosition:id,name', 'mutations.creator:id,name',
        ]);

        $user = $request->user();
        $canManageAccount = $user->can('users.view');

        return Inertia::render('employees/show', [
            'employee' => [
                ...$employee->only(['id', 'employee_number', 'name', 'gender', 'birth_place', 'phone', 'email', 'address', 'is_active']),
                'birth_date' => $employee->birth_date?->toDateString(),
                'joined_at' => $employee->joined_at?->toDateString(),
                'work_unit' => $employee->workUnit?->name,
                'work_unit_id' => $employee->work_unit_id,
                'position' => $employee->position?->name,
                'position_id' => $employee->position_id,
                'employment_status' => $employee->employmentStatus?->name,
                'supervisor' => $employee->supervisor?->only(['id', 'name', 'employee_number']),
                'work_location' => $employee->workLocation?->name,
                'work_shift' => $employee->workShift ? $employee->workShift->name.' ('.substr($employee->workShift->start_time, 0, 5).'–'.substr($employee->workShift->end_time, 0, 5).')' : null,
            ],
            'account' => $employee->user && ($canManageAccount || $employee->user_id === $user->id) ? [
                'id' => $employee->user->id,
                'email' => $employee->user->email,
                'is_active' => $employee->user->is_active,
                'deactivated_at' => $employee->user->deactivated_at?->toIso8601String(),
                'deactivation_reason' => $employee->user->deactivation_reason,
                'last_login_at' => $employee->user->last_login_at?->toIso8601String(),
                'is_super_admin' => $employee->user->isSuperAdmin(),
                'roles' => $employee->user->roles->map->only(['id', 'name'])->values(),
                'permissions' => $employee->user->permissions->pluck('name')->values(),
                'effective_permissions' => $employee->user->isSuperAdmin() ? ['*'] : $employee->user->permissionNames(),
            ] : null,
            'mutations' => $user->can('employee-mutations.view') || $employee->user_id === $user->id
                ? $employee->mutations->map(fn ($mutation) => [
                    'id' => $mutation->id,
                    'effective_date' => $mutation->effective_date->toDateString(),
                    'from_work_unit' => $mutation->fromWorkUnit?->name,
                    'to_work_unit' => $mutation->toWorkUnit?->name,
                    'from_position' => $mutation->fromPosition?->name,
                    'to_position' => $mutation->toPosition?->name,
                    'decree_number' => $mutation->decree_number,
                    'reason' => $mutation->reason,
                    'created_by' => $mutation->creator?->name,
                ])->values()
                : null,
            'activities' => $employee->user_id && ($user->can('audit.view') || $employee->user_id === $user->id)
                ? AuditLog::query()
                    ->where('user_id', $employee->user_id)
                    ->latest('id')
                    ->limit(20)
                    ->get(['id', 'event', 'ip_address', 'created_at'])
                    ->map(fn (AuditLog $log) => ['id' => $log->id, 'event' => $log->event, 'ip_address' => $log->ip_address, 'created_at' => $log->created_at->toIso8601String()])
                : null,
            'options' => $this->formOptions(),
            'accessOptions' => $canManageAccount ? [
                'roles' => Role::query()->orderBy('name')->get(['id', 'name', 'is_super_admin']),
                'matrix' => $catalog->matrix(),
                'actions' => $catalog->actions(),
            ] : null,
            'can' => [
                'update' => $user->can('update', $employee),
                'delete' => $user->can('delete', $employee),
                'createMutation' => $user->can('employee-mutations.create'),
                'createAccount' => $user->can('users.create'),
                'updateAccess' => $user->can('users.update'),
                'manageAccount' => $user->can('users.manage'),
            ],
        ]);
    }

    public function edit(Employee $employee): Response
    {
        $this->authorize('update', $employee);

        return Inertia::render('employees/form', [
            'employee' => [
                ...$employee->only(['id', 'employee_number', 'name', 'gender', 'birth_place', 'phone', 'email', 'address', 'employment_status_id', 'supervisor_id', 'is_active', 'work_unit_id', 'position_id', 'work_location_id', 'work_shift_id']),
                'birth_date' => $employee->birth_date?->toDateString(),
                'joined_at' => $employee->joined_at?->toDateString(),
            ],
            'options' => $this->formOptions(),
        ]);
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        DB::transaction(function () use ($request, $employee): void {
            $employee->update($request->validated());

            if ($employee->wasChanged()) {
                $this->auditLogger->logModelChange('employees.updated', $employee);
            }

            if ($employee->wasChanged('name') && $employee->user !== null) {
                $employee->user->update(['name' => $employee->name]);
            }
        });

        return to_route('employees.show', $employee)->with('success', 'Data pegawai berhasil diperbarui.');
    }

    public function destroy(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('delete', $employee);

        if ($employee->user?->is_active) {
            return back()->with('error', 'Nonaktifkan akun login pegawai terlebih dahulu sebelum menghapus data.');
        }

        DB::transaction(function () use ($employee): void {
            $employee->delete();
            $this->auditLogger->log('employees.deleted', $employee, oldValues: $employee->only(['employee_number', 'name']));
        });

        return to_route('employees.index')->with('success', 'Data pegawai dihapus (arsip).');
    }

    /**
     * @return array<string, mixed>
     */
    protected function formOptions(): array
    {
        $columns = ['id', 'name', 'is_active'];

        return [
            'work_units' => WorkUnit::query()->orderBy('name')->get($columns),
            'positions' => Position::query()->orderBy('name')->get($columns),
            'employment_statuses' => EmploymentStatus::query()->orderBy('name')->get($columns),
            'supervisors' => Employee::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'employee_number']),
            'work_locations' => WorkLocation::query()->orderBy('name')->get($columns),
            'work_shifts' => WorkShift::query()->orderBy('start_time')->get($columns),
        ];
    }
}
