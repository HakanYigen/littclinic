<?php

namespace Database\Factories\Modules\Users\Models;

use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'employee_no' => 'EMP-'.fake()->unique()->numberBetween(1000, 99999),
            'department_id' => null,
            'job_title' => fake()->jobTitle(),
            'hire_date' => fake()->date(),
            'employment_status' => Employee::STATUS_ACTIVE,
            'is_active' => true,
            'work_days' => [1, 2, 3, 4, 5],
            'work_start' => '08:00',
            'work_end' => '18:00',
        ];
    }
}
