<?php

namespace Database\Factories\Modules\Appointments\Models;

use App\Modules\Appointments\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'plate' => strtoupper(fake()->bothify('34 ?## ##')),
            'description' => null,
            'is_active' => true,
        ];
    }
}
