<?php

namespace Database\Factories\Modules\Patients\Models;

use App\Modules\Patients\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    protected $model = Patient::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_no' => 'MB-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'birth_date' => fake()->date(),
            'gender' => fake()->randomElement(Patient::GENDERS),
            'phone_primary' => '+905'.fake()->numerify('#########'),
            'email' => fake()->safeEmail(),
            'status' => Patient::STATUS_ACTIVE,
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Patient::STATUS_ARCHIVED,
        ]);
    }

    public function restricted(?string $reason = null): static
    {
        return $this->state(fn (array $attributes) => [
            'is_restricted' => true,
            'restriction_reason' => $reason,
            'restricted_at' => now(),
        ]);
    }
}
