<?php

namespace App\Http\Controllers\IdentityAccess;

use App\Http\Controllers\Controller;
use App\Http\Requests\IdentityAccess\CopyAccessRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\AccessCopier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Salin hak akses dari pegawai/role ke banyak pegawai (replace/merge),
 * dengan pratinjau sebelum konfirmasi.
 */
class AccessCopyController extends Controller
{
    public function __construct(protected AccessCopier $copier) {}

    public function create(): Response
    {
        Gate::authorize('access.manage');

        return $this->page();
    }

    public function preview(CopyAccessRequest $request): Response
    {
        return $this->page(
            preview: $this->copier->preview(
                $request->validated('source_type'),
                (int) $request->validated('source_id'),
                array_map('intval', $request->validated('target_ids')),
                $request->validated('mode'),
            ),
            input: $request->validated(),
        );
    }

    public function store(CopyAccessRequest $request): RedirectResponse
    {
        $count = $this->copier->apply(
            $request->user(),
            $request->validated('source_type'),
            (int) $request->validated('source_id'),
            array_map('intval', $request->validated('target_ids')),
            $request->validated('mode'),
            $request->validated('reason'),
        );

        return to_route('access.copy.create')->with('success', "Hak akses berhasil disalin ke {$count} pengguna.");
    }

    /**
     * @param  list<array<string, mixed>>|null  $preview
     * @param  array<string, mixed>|null  $input
     */
    protected function page(?array $preview = null, ?array $input = null): Response
    {
        return Inertia::render('access/copy', [
            'users' => User::query()
                ->leftJoin('employees', 'employees.user_id', '=', 'users.id')
                ->orderBy('users.name')
                ->get(['users.id', 'users.name', 'users.email', 'users.is_active', 'employees.employee_number']),
            'roles' => Role::query()->orderBy('name')->get(['id', 'name', 'is_super_admin']),
            'preview' => $preview,
            'input' => $input,
        ]);
    }
}
