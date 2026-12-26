<?php

namespace Database\Factories\Modules\Patients\Models;

use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientContact>
 */
class PatientContactFactory extends Factory
{
    protected $model = PatientContact::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'relation' => 'self',
            'name' => fake()->name(),
            'phone' => '+905'.fake()->numerify('#########'),
            'email' => null,
            'sms_consent' => true,
            'whatsapp_consent' => true,
            'is_active' => true,
            'is_primary' => true,
        ];
    }

    public function withoutSmsConsent(): static
    {
        return $this->state(fn (array $attributes) => [
            'sms_consent' => false,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function notPrimary(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_primary' => false,
        ]);
    }
}
