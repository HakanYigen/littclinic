<?php

namespace Tests\Feature\Modules\Appointments;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Patients\Models\Patient;
use App\Modules\Services\Models\Service;
use App\Modules\Users\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * İptal edilmiş randevuların kalıcı olarak silinmesi.
 */
class AppointmentDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function makeAppointment(string $status, ?Employee $employee = null): Appointment
    {
        $appointment = Appointment::query()->create([
            'patient_id' => Patient::factory()->create()->id,
            'start_at' => now()->addDays(2)->setTime(14, 0),
            'end_at' => now()->addDays(2)->setTime(15, 0),
            'status' => $status,
            'location_type' => 'center',
        ]);

        if ($employee) {
            $appointment->employees()->sync([$employee->id]);
        }

        return $appointment;
    }

    public function test_cancelled_appointment_can_be_deleted_with_related_rows(): void
    {
        $reception = $this->actingAsRole('reception');

        $employee = Employee::factory()->create();
        $service = Service::query()->create(['code' => 'FZT', 'name' => 'Fizyoterapi', 'duration_minutes' => 30]);

        $appointment = $this->makeAppointment('cancelled', $employee);
        $appointment->services()->sync([$service->id]);
        $appointment->cancellations()->create([
            'cancelled_by' => $reception->id,
            'cancelled_at' => now(),
            'reason' => 'Hasta talebi',
        ]);
        $appointment->statusHistory()->create([
            'from_status' => 'scheduled',
            'to_status' => 'cancelled',
            'changed_by' => $reception->id,
            'reason' => 'Hasta talebi',
        ]);
        $appointment->reminders()->create([
            'channel' => 'sms',
            'send_at' => now()->addHour(),
            'status' => 'cancelled',
            'dedup_key' => 'appointment_reminder:'.$appointment->id.':test',
        ]);

        $this->deleteJson("/api/v1/appointments/{$appointment->id}")->assertOk();

        $this->assertDatabaseMissing('appointments', ['id' => $appointment->id]);
        $this->assertDatabaseMissing('appointment_employees', ['appointment_id' => $appointment->id]);
        $this->assertDatabaseMissing('appointment_services', ['appointment_id' => $appointment->id]);
        $this->assertDatabaseMissing('appointment_cancellations', ['appointment_id' => $appointment->id]);
        $this->assertDatabaseMissing('appointment_status_history', ['appointment_id' => $appointment->id]);
        $this->assertDatabaseMissing('appointment_reminders', ['appointment_id' => $appointment->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'appointments.delete',
            'subject_id' => $appointment->id,
        ]);
    }

    public function test_only_cancelled_appointments_can_be_deleted(): void
    {
        $this->actingAsRole('reception');

        foreach (['scheduled', 'confirmed', 'completed', 'no_show'] as $status) {
            $appointment = $this->makeAppointment($status);

            $this->deleteJson("/api/v1/appointments/{$appointment->id}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors('appointment');

            $this->assertDatabaseHas('appointments', ['id' => $appointment->id]);
        }
    }

    public function test_users_without_permission_cannot_delete_appointments(): void
    {
        $this->actingAsRole('staff');

        $appointment = $this->makeAppointment('cancelled');

        $this->deleteJson("/api/v1/appointments/{$appointment->id}")->assertForbidden();
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id]);
    }

    public function test_delete_permission_is_attached_to_admin_and_reception_roles(): void
    {
        $reception = $this->actingAsRole('reception');
        $this->assertTrue($reception->hasPermission('appointments.delete'));

        $businessAdmin = $this->actingAsRole('business_admin');
        $this->assertTrue($businessAdmin->hasPermission('appointments.delete'));

        $staff = $this->actingAsRole('staff');
        $this->assertFalse($staff->hasPermission('appointments.delete'));
    }
}
