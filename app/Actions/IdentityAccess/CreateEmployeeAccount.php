<?php

namespace App\Actions\IdentityAccess;

use App\Models\Employee;
use App\Models\User;
use App\Services\Access\AccessGrantGuard;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Membuat akun login untuk pegawai dan menautkannya.
 */
class CreateEmployeeAccount
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected AccessGrantGuard $grantGuard,
    ) {}

    /**
     * @param  list<int>  $roleIds
     */
    public function handle(User $actor, Employee $employee, string $email, string $password, array $roleIds = []): User
    {
        if ($employee->user_id !== null) {
            throw ValidationException::withMessages(['email' => 'Pegawai ini sudah memiliki akun.']);
        }

        $this->grantGuard->ensureCanGrant($actor, $roleIds);

        return DB::transaction(function () use ($employee, $email, $password, $roleIds): User {
            $user = User::query()->create([
                'name' => $employee->name,
                'email' => $email,
                'password' => $password,
            ]);

            $user->roles()->sync($roleIds);
            $employee->user()->associate($user)->save();

            $this->auditLogger->log('users.created', $user, newValues: [
                'email' => $email,
                'employee_id' => $employee->id,
                'roles' => $user->roles()->pluck('name')->all(),
            ]);

            return $user;
        });
    }
}
