<?php

namespace Tests\Feature\Modules\Appointments;

use App\Modules\Appointments\Enums\WaitPolicy;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\SchedulingConflict;
use App\Modules\Appointments\Services\TransportPlanner;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Employee;
use App\Shared\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchedulingExtrasTest extends TestCase
{
    use RefreshDatabase;

    public function test_transport_planner_applies_buffer_to_last_interval(): void
    {
        $start = CarbonImmutable::parse('2026-12-18 14:00:00', 'Europe/Istanbul');
        $pickup = $start->subMinutes(30);

        $intervals = TransportPlanner::intervalsFor(
            $pickup,
            30,
            $start,
            $start->addHour(),
            WaitPolicy::DropOff,
            false,
            null,
            10,
        );

        $this->assertCount(1, $intervals);
        $this->assertSame('14:10', $intervals[0][1]->setTimezone('Europe/Istanbul')->format('H:i'));
    }

    public function test_appointment_without_services_uses_staff_default_duration(): void
    {
        $this->actingAsRole('reception');
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Europe/Istanbul'));

        $employee = Employee::factory()->create(['default_duration_minutes' => 45]);
        $patient = Patient::factory()->create();

        $id = $this->postJson('/api/v1/appointments', [
            'patient_id' => $patient->id,
            'starts_at' => CarbonImmutable::parse('2026-12-18 14:00:00', 'Europe/Istanbul')->toIso8601String(),
            'employee_ids' => [$employee->id],
        ])->assertCreated()->json('data.id');

        $appointment = Appointment::query()->findOrFail($id);

        $this->assertSame(45, (int) $appointment->start_at->diffInMinutes($appointment->end_at));
    }

    public function test_scheduling_conflict_can_be_marked_resolved(): void
    {
        $this->actingAsRole('business_admin');

        $conflict = SchedulingConflict::query()->create([
            'resource_type' => 'employee',
            'resource_id' => 1,
            'conflict_type' => 'overlap',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'resolved' => false,
        ]);

        $this->patchJson("/api/v1/scheduling/conflicts/{$conflict->id}/resolve")
            ->assertOk()
            ->assertJsonPath('data.resolved', true);

        $this->assertTrue($conflict->fresh()->resolved);

        $this->getJson('/api/v1/scheduling/conflicts')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_reminder_hours_setting_accepts_csv_and_rejects_invalid(): void
    {
        $this->actingAsRole('business_admin');

        $this->patchJson('/api/v1/scheduling/settings', ['reminder_hours_before' => '48, 24,2'])
            ->assertOk()
            ->assertJsonPath('data.reminder_hours_before', '48,24,2');

        $this->assertSame('48,24,2', Setting::get('notifications.reminder_hours_before'));

        $this->patchJson('/api/v1/scheduling/settings', ['reminder_hours_before' => 'abc,0'])
            ->assertUnprocessable();
    }
}
