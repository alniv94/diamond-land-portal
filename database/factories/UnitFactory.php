<?php

namespace Database\Factories;

use App\Models\Unit;
use App\Models\UnitOwner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

class UnitFactory extends Factory
{
    protected $model = Unit::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['name' => fake()->unique()->bothify('Unit-###'), 'area_size' => '32.00', 'occupancy_status' => 'OCCUPIED'];
    }

    public function ownedBy(UnitOwner $owner): static
    {
        return $this->afterCreating(fn (Unit $unit) => $owner->units()->attach($unit->id, ['ownership_percentage' => 100, 'is_primary' => true]));
    }

    public function create($attributes = [], ?Model $parent = null): Collection|Model
    {
        return Unit::withoutEvents(fn () => parent::create($attributes, $parent));
    }
}
