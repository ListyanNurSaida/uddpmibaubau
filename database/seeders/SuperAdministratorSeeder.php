<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SuperAdministratorSeeder extends Seeder
{
    /**
     * Buat akun Super Administrator pertama bila belum ada.
     *
     * Email diambil dari SUPERADMIN_EMAIL. Kata sandi dari SUPERADMIN_PASSWORD
     * atau dibuat acak dan ditampilkan SEKALI di konsol. Segera ganti setelah login.
     */
    public function run(): void
    {
        $role = Role::query()->where('is_super_admin', true)->firstOrFail();

        if ($role->users()->exists()) {
            $this->command?->info('Super Administrator sudah ada, dilewati.');

            return;
        }

        $email = (string) env('SUPERADMIN_EMAIL', 'admin@example.com');
        $password = (string) (env('SUPERADMIN_PASSWORD') ?: Str::password(16, symbols: false));

        $user = User::query()->firstOrCreate(['email' => $email], [
            'name' => 'Super Administrator',
            'password' => $password,
            'email_verified_at' => now(),
        ]);

        $user->roles()->syncWithoutDetaching([$role->id]);

        $this->command?->warn("Super Administrator: {$email}");

        if (! env('SUPERADMIN_PASSWORD')) {
            $this->command?->warn("Kata sandi sementara: {$password}  (segera ganti setelah login)");
        }
    }
}
