<?php

namespace Database\Factories;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
            'deactivated_at' => now(),
            'deactivation_reason' => 'Dinonaktifkan untuk pengujian',
        ]);
    }

    /**
     * Berikan permission langsung, contoh: ->withPermissions('employees.view').
     */
    public function withPermissions(string ...$permissions): static
    {
        return $this->afterCreating(function (User $user) use ($permissions): void {
            $ids = collect($permissions)->map(function (string $name): int {
                [$resource, $action] = explode('.', $name, 2);

                return Permission::query()->firstOrCreate(['name' => $name], ['resource' => $resource, 'action' => $action])->id;
            });

            $user->permissions()->syncWithoutDetaching($ids);
        });
    }

    public function superAdmin(): static
    {
        return $this->afterCreating(function (User $user): void {
            $role = Role::query()->firstOrCreate(
                ['slug' => 'super-administrator'],
                ['name' => 'Super Administrator', 'is_super_admin' => true, 'is_system' => true],
            );

            $user->roles()->syncWithoutDetaching([$role->id]);
        });
    }
}
