<?php

namespace Database\Factories;

use App\Authorization\RoleName;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->name(),
            'username' => null,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function student(): static
    {
        return $this->state(fn (): array => [
            'username' => 'siswa_'.fake()->unique()->numerify('#####'),
            'email' => null,
            'email_verified_at' => null,
        ]);
    }

    public function superAdmin(): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => null,
            'username' => null,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
        ])->afterCreating(function (User $user): void {
            (new PermissionSeeder)->run();
            (new RoleSeeder)->run();
            $user->assignTenantRole(RoleName::SuperAdmin);
        });
    }

    public function withRole(RoleName $role): static
    {
        return $this->afterCreating(function (User $user) use ($role): void {
            $user->assignTenantRole($role);
        });
    }

    public function unverified(): static
    {
        return $this->state(fn (): array => [
            'email_verified_at' => null,
        ]);
    }
}
