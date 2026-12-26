<?php

namespace Database\Factories\Modules\Appointments\Models;

use App\Modules\Appointments\Models\Driver;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Driver>
 */
class DriverFactory extends Factory
{
    protected $model = Driver::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+905'.fake()->numerify('#########'),
            'employee_id' => null,
            'work_start' => '08:00',
            'work_end' => '18:00',
            'is_active' => true,
        ];
    }
}
