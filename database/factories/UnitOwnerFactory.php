<?php

namespace Database\Factories;

use App\Models\UnitOwner;
use Illuminate\Database\Eloquent\Factories\Factory;

class UnitOwnerFactory extends Factory
{
    protected $model = UnitOwner::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['owner_type' => 'individual', 'email' => fake()->unique()->safeEmail(), 'password' => 'OwnerPass123', 'status' => 'Active', 'contact_number' => '09171234567', 'address' => 'Test address', 'credit_balance' => '50.00'];
    }
}
