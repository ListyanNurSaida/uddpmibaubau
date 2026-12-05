<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\EmployeeMasterRequest;
use App\Models\Employee;
use App\Services\Audit\AuditLogger;
use App\Support\EmployeeMasterType;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Satu layar untuk master unit kerja, jabatan, dan status pegawai.
 */
class EmployeeMasterController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request, string $type = 'work-units'): Response
    {
        Gate::authorize('employee-masters.view');

        $masterType = EmployeeMasterType::from($type);
        $model = $masterType->model();

        $records = TableQuery::fromRequest($request, sortable: ['code', 'name', 'created_at'], searchable: ['code', 'name'], defaultSort: 'name', defaultDirection: 'asc')
            ->apply($model::query()->withCount('employees'));

        return Inertia::render('employees/masters', [
            'type' => $masterType->value,
            'types' => collect(EmployeeMasterType::cases())->map(fn (EmployeeMasterType $case) => ['value' => $case->value, 'label' => $case->label()]),
            'records' => $records,
            'query' => $request->only(['search', 'sort', 'direction', 'per_page', 'page']),
            'can' => [
                'create' => $request->user()->can('employee-masters.create'),
                'update' => $request->user()->can('employee-masters.update'),
                'delete' => $request->user()->can('employee-masters.delete'),
            ],
        ]);
    }

    public function store(EmployeeMasterRequest $request, string $type): RedirectResponse
    {
        $masterType = EmployeeMasterType::from($type);
        $record = $masterType->model()::query()->create($request->validated());

        $this->auditLogger->log('employee-masters.created', $record, newValues: $record->only(['code', 'name', 'is_active']));

        return back()->with('success', "{$masterType->label()} berhasil ditambahkan.");
    }

    public function update(EmployeeMasterRequest $request, string $type, int $id): RedirectResponse
    {
        $masterType = EmployeeMasterType::from($type);
        $record = $masterType->model()::query()->findOrFail($id);
        $record->update($request->validated());

        if ($record->wasChanged()) {
            $this->auditLogger->logModelChange('employee-masters.updated', $record);
        }

        return back()->with('success', "{$masterType->label()} berhasil diperbarui.");
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        Gate::authorize('employee-masters.delete');

        $masterType = EmployeeMasterType::from($type);
        $record = $masterType->model()::query()->findOrFail($id);

        if (Employee::query()->where($masterType->employeeColumn(), $record->getKey())->exists()) {
            return back()->with('error', "{$masterType->label()} masih dipakai pegawai. Nonaktifkan saja bila tidak digunakan lagi.");
        }

        $record->delete();
        $this->auditLogger->log('employee-masters.deleted', $record, oldValues: $record->only(['code', 'name']));

        return back()->with('success', "{$masterType->label()} berhasil dihapus.");
    }
}
