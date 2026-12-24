<?php

namespace Database\Factories;

use App\Enums\OrganizationStatus;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 99999),
            'email' => fake()->companyEmail(),
            'phone' => '+91 '.fake()->numerify('9#########'),
            'website' => 'https://'.fake()->domainName(),
            'address' => fake()->streetAddress(),
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'country' => 'IN',
            'postal_code' => '560001',
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'status' => OrganizationStatus::Active->value,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => OrganizationStatus::Inactive->value]);
    }
}
