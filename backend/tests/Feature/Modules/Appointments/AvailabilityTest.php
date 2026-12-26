<?php

namespace Tests\Feature\Modules\Appointments;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_suggests_conflict_free_slots_within_business_hours(): void
    {
        $employee = Employee::factory()->create(['work_days' => [1, 2, 3, 4, 5, 6, 7]]);

        // 14:00–15:00 dolu (Europe/Istanbul 14:00 = UTC 11:00)
        $busy = Appointment::query()->create([
            'patient_id' => Patient::factory()->create()->id,
            'start_at' => CarbonImmutable::parse('2026-12-15 14:00:00', 'Europe/Istanbul')->utc(),
            'end_at' => CarbonImmutable::parse('2026-12-15 15:00:00', 'Europe/Istanbul')->utc(),
            'status' => 'scheduled',
            'location_type' => 'center',
        ]);
        $busy->employees()->sync([$employee->id]);

        $this->actingAsRole('reception');

        $response = $this->postJson('/api/v1/appointments/availability', [
            'date' => '2026-12-15',
            'duration_minutes' => 60,
            'employee_ids' => [$employee->id],
            'limit' => 5,
        ])->assertOk();

        $slots = $response->json('data');

        $this->assertNotEmpty($slots);

        foreach ($slots as $slot) {
            $start = CarbonImmutable::parse($slot['starts_at'])->setTimezone('Europe/Istanbul');

            // İş saatleri içinde (08:00–18:00)
            $this->assertGreaterThanOrEqual('08:00', $start->format('H:i'));
            $this->assertLessThanOrEqual('17:00', $start->format('H:i'));

            // Dolu aralıkla çakışmaz
            $this->assertNotSame('11:00', $start->setTimezone('UTC')->format('H:i'));
        }
    }

    public function test_respects_employee_work_days(): void
    {
        // Yalnızca pazartesi çalışan personel
        $employee = Employee::factory()->create(['work_days' => [1]]);

        $this->actingAsRole('reception');

        $response = $this->postJson('/api/v1/appointments/availability', [
            'date' => '2026-12-13', // Pazar
            'duration_minutes' => 30,
            'employee_ids' => [$employee->id],
            'limit' => 3,
        ])->assertOk();

        foreach ($response->json('data') as $slot) {
            $dayOfWeek = CarbonImmutable::parse($slot['starts_at'])->setTimezone('Europe/Istanbul')->dayOfWeekIso;
            $this->assertSame(1, $dayOfWeek);
        }
    }
}
