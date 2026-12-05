<?php

namespace App\Http\Controllers\IdentityAccess;

use App\Actions\IdentityAccess\CreateEmployeeAccount;
use App\Actions\IdentityAccess\ForceLogoutUser;
use App\Actions\IdentityAccess\SetUserActiveStatus;
use App\Actions\IdentityAccess\SyncUserAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\IdentityAccess\StoreEmployeeAccountRequest;
use App\Http\Requests\IdentityAccess\UpdateUserAccessRequest;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Pengelolaan akun login milik pegawai: buat akun, atur hak akses,
 * nonaktifkan/aktifkan, dan force logout.
 */
class EmployeeAccountController extends Controller
{
    public function store(StoreEmployeeAccountRequest $request, Employee $employee, CreateEmployeeAccount $createAccount): RedirectResponse
    {
        $createAccount->handle(
            $request->user(),
            $employee,
            $request->validated('email'),
            $request->validated('password'),
            array_map('intval', $request->validated('roles', [])),
        );

        return back()->with('success', 'Akun login berhasil dibuat.');
    }

    public function updateAccess(UpdateUserAccessRequest $request, Employee $employee, SyncUserAccess $syncAccess): RedirectResponse
    {
        $user = $this->accountOf($employee);

        $syncAccess->handle(
            $request->user(),
            $user,
            array_map('intval', $request->validated('roles', [])),
            Permission::query()->whereIn('name', $request->validated('permissions', []))->pluck('id')->all(),
        );

        return back()->with('success', 'Hak akses berhasil diperbarui.');
    }

    public function deactivate(Request $request, Employee $employee, SetUserActiveStatus $setStatus): RedirectResponse
    {
        Gate::authorize('users.manage');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']], attributes: ['reason' => 'alasan']);

        $setStatus->deactivate($request->user(), $this->accountOf($employee), $validated['reason']);

        return back()->with('success', 'Akun dinonaktifkan dan seluruh sesinya diakhiri.');
    }

    public function activate(Employee $employee, SetUserActiveStatus $setStatus): RedirectResponse
    {
        Gate::authorize('users.manage');

        $setStatus->activate($this->accountOf($employee));

        return back()->with('success', 'Akun diaktifkan kembali.');
    }

    public function forceLogout(Request $request, Employee $employee, ForceLogoutUser $forceLogout): RedirectResponse
    {
        Gate::authorize('users.manage');

        $user = $this->accountOf($employee);

        if ($user->is($request->user())) {
            return back()->with('error', 'Gunakan menu Keluar untuk mengakhiri sesi Anda sendiri.');
        }

        $sessions = $forceLogout->handle($user, $request->input('reason'));

        return back()->with('success', "Sesi pengguna diakhiri ({$sessions} sesi).");
    }

    protected function accountOf(Employee $employee): User
    {
        abort_if($employee->user === null, 404, 'Pegawai belum memiliki akun.');

        return $employee->user;
    }
}
