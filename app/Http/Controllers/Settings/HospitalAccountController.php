<?php

namespace App\Http\Controllers\Settings;

use App\Actions\IdentityAccess\ForceLogoutUser;
use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akun portal rumah sakit. Akun hanya mendapat role "Portal Rumah Sakit"
 * dan tidak dapat diberi hak akses internal UDD.
 */
class HospitalAccountController extends Controller
{
    public const PORTAL_ROLE = 'portal-rumah-sakit';

    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request, Hospital $hospital): Response
    {
        Gate::authorize('hospitals.manage');

        return Inertia::render('settings-admin/hospital-accounts', [
            'hospital' => $hospital->only(['id', 'code', 'name', 'is_active']),
            'accounts' => User::query()->where('hospital_id', $hospital->id)->orderBy('name')->get()
                ->map(fn (User $user) => [
                    ...$user->only(['id', 'name', 'email', 'is_active']),
                    'last_login_at' => $user->last_login_at?->toIso8601String(),
                ]),
            'newPassword' => $request->session()->get('portal_password'),
        ]);
    }

    public function store(Request $request, Hospital $hospital): RedirectResponse
    {
        Gate::authorize('hospitals.manage');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
        ], attributes: ['name' => 'nama petugas RS', 'email' => 'email']);

        $role = Role::query()->where('slug', self::PORTAL_ROLE)->first();
        abort_if($role === null, 500, 'Role "Portal Rumah Sakit" belum tersedia. Jalankan php artisan access:sync-permissions.');

        $password = Str::password(14, symbols: false);

        $user = DB::transaction(function () use ($validated, $hospital, $password, $role): User {
            $user = User::query()->create([...$validated, 'password' => Hash::make($password), 'is_active' => true]);
            $user->forceFill(['hospital_id' => $hospital->id, 'email_verified_at' => now()])->save();
            $user->roles()->sync([$role->id]);

            return $user;
        });

        $this->auditLogger->log('hospital_accounts.created', $user, newValues: ['hospital' => $hospital->name, 'email' => $user->email]);

        return back()->with('success', 'Akun portal dibuat. Sampaikan kata sandi sementara secara aman; tampil sekali.')->with('portal_password', ['email' => $user->email, 'password' => $password]);
    }

    public function resetPassword(Request $request, Hospital $hospital, User $user, ForceLogoutUser $forceLogout): RedirectResponse
    {
        Gate::authorize('hospitals.manage');
        abort_unless($user->hospital_id === $hospital->id, 404);

        $password = Str::password(14, symbols: false);
        $user->forceFill(['password' => Hash::make($password)])->save();
        $forceLogout->handle($user, 'Reset kata sandi portal');
        $this->auditLogger->log('hospital_accounts.password_reset', $user);

        return back()->with('success', 'Kata sandi direset; sesi lama diakhiri.')->with('portal_password', ['email' => $user->email, 'password' => $password]);
    }

    public function toggle(Request $request, Hospital $hospital, User $user, ForceLogoutUser $forceLogout): RedirectResponse
    {
        Gate::authorize('hospitals.manage');
        abort_unless($user->hospital_id === $hospital->id, 404);

        $active = ! $user->is_active;
        $user->forceFill(['is_active' => $active, 'deactivated_at' => $active ? null : now()])->save();

        if (! $active) {
            $forceLogout->handle($user, 'Akun portal dinonaktifkan');
        }

        $this->auditLogger->log($active ? 'hospital_accounts.activated' : 'hospital_accounts.deactivated', $user);

        return back()->with('success', $active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
    }
}
