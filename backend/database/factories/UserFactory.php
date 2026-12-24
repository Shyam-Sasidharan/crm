<?php

namespace Database\Factories;

use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+91 '.fake()->numerify('9#########'),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('StrongPass123!'),
            'status' => UserStatus::Active->value,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => [
            'email_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'status' => UserStatus::Inactive->value,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => UserStatus::Pending->value,
            'email_verified_at' => null,
        ]);
    }
}
