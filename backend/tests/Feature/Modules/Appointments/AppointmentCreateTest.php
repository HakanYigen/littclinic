<?php

namespace Tests\Feature\Modules\Appointments;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentReminder;
use App\Modules\Appointments\Models\Driver;
use App\Modules\Appointments\Models\Vehicle;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Patients\Models\Patient;
use App\Modules\Services\Models\Service;
use App\Modules\Users\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentCreateTest extends TestCase
{
    use RefreshDatabase;

    private function iso(int $dayOffset, int $hour, int $minute = 0): string
    {
        return now()->addDays($dayOffset)->setTime($hour, $minute)->toIso8601String();
    }

    public function test_create_sums_service_durations_and_syncs_relations(): void
    {
        $employee = Employee::factory()->create();
        $patient = Patient::factory()->create();
        $serviceA = Service::query()->create(['code' => 'A', 'name' => 'Hizmet A', 'duration_minutes' => 30]);
        $serviceB = Service::query()->create(['code' => 'B', 'name' => 'Hizmet B', 'duration_minutes' => 45]);

        $this->actingAsRole('reception');

        $start = $this->iso(2, 14);

        $response = $this->postJson('/api/v1/appointments', [
            'patient_id' => $patient->id,
            'starts_at' => $start,
            'employee_ids' => [$employee->id],
            'service_ids' => [$serviceA->id, $serviceB->id],
        ])->assertCreated();

        $appointment = Appointment::query()->with(['services', 'employees'])->findOrFail($response->json('data.id'));

        $this->assertSame(
            now()->addDays(2)->setTime(15, 15)->toIso8601String(),
            $appointment->end_at->toIso8601String(),
        );
        $this->assertCount(2, $appointment->services);
        $this->assertCount(1, $appointment->employees);
    }

    public function test_conflict_response_contains_modal_payload(): void
    {
        $employee = Employee::factory()->create();
        $existingPatient = Patient::factory()->create();

        $existing = Appointment::query()->create([
            'patient_id' => $existingPatient->id,
            'start_at' => now()->addDay()->setTime(14, 0),
            'end_at' => now()->addDay()->setTime(15, 0),
            'status' => 'scheduled',
            'location_type' => 'center',
        ]);
        $existing->employees()->sync([$employee->id]);

        $this->actingAsRole('reception');

        $response = $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
        ])->assertStatus(409);

        $response->assertJsonStructure([
            'message',
            'conflicts' => [[
                'resource_type', 'resource_label', 'resource_name',
                'existing_appointment' => ['id', 'patient_name', 'starts_at', 'ends_at'],
                'overlap' => ['starts_at', 'ends_at'],
                'type',
            ]],
            'alternatives',
        ]);
    }

    /** Kabul testi 8: yetkisiz kullanıcı çakışmayı geçersiz kılamaz. */
    public function test_override_requires_permission(): void
    {
        $employee = Employee::factory()->create();

        Appointment::query()->create([
            'patient_id' => Patient::factory()->create()->id,
            'start_at' => now()->addDay()->setTime(14, 0),
            'end_at' => now()->addDay()->setTime(15, 0),
            'status' => 'scheduled',
            'location_type' => 'center',
        ])->employees()->sync([$employee->id]);

        $this->actingAsRole('reception'); // resepsiyonda override yetkisi YOK

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
            'override' => true,
            'override_reason' => 'Hasta acil',
        ])->assertForbidden();
    }

    /** Kabul testi 9: yetkili istisna onayı gerekçe + audit log ile kaydedilir. */
    public function test_business_admin_override_records_reason_conflicts_and_audit(): void
    {
        $admin = $this->actingAsRole('business_admin');

        $employee = Employee::factory()->create();

        $existing = Appointment::query()->create([
            'patient_id' => Patient::factory()->create()->id,
            'start_at' => now()->addDay()->setTime(14, 0),
            'end_at' => now()->addDay()->setTime(15, 0),
            'status' => 'scheduled',
            'location_type' => 'center',
        ]);
        $existing->employees()->sync([$employee->id]);

        $response = $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
            'override' => true,
            'override_reason' => 'Aynı hasta takip seansı, kabul edildi',
        ])->assertCreated();

        $this->assertTrue($response->json('conflicts_recorded'));

        $appointmentId = $response->json('data.id');

        $this->assertDatabaseHas('conflict_overrides', [
            'appointment_id' => $appointmentId,
            'reason' => 'Aynı hasta takip seansı, kabul edildi',
            'overridden_by' => $admin->id,
        ]);

        $this->assertDatabaseHas('scheduling_conflicts', [
            'proposed_appointment_id' => $appointmentId,
            'existing_appointment_id' => $existing->id,
            'resolved' => false,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'appointments.conflict_override',
            'subject_id' => $appointmentId,
            'actor_id' => $admin->id,
        ]);
    }

    public function test_override_without_reason_is_rejected(): void
    {
        $this->actingAsRole('business_admin');

        $employee = Employee::factory()->create();

        Appointment::query()->create([
            'patient_id' => Patient::factory()->create()->id,
            'start_at' => now()->addDay()->setTime(14, 0),
            'end_at' => now()->addDay()->setTime(15, 0),
            'status' => 'scheduled',
            'location_type' => 'center',
        ])->employees()->sync([$employee->id]);

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
            'override' => true,
            'override_reason' => '  ',
        ])->assertUnprocessable()->assertJsonValidationErrors('override_reason');
    }

    /** Ulaşım planı eksikliği: kayıt yapılır, uyarı döner. */
    public function test_transport_warning_when_driver_missing(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAsRole('reception');

        $response = $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(2, 10),
            'employee_ids' => [$employee->id],
            'location_type' => 'home',
        ])->assertCreated();

        $this->assertNotEmpty($response->json('transport_warnings'));
        $this->assertTrue($response->json('data.transport_required'));
    }

    public function test_reminder_is_created_for_primary_consented_contact(): void
    {
        $employee = Employee::factory()->create();
        $patient = Patient::factory()->create();
        $patient->contacts()->create([
            'relation' => 'self',
            'name' => $patient->full_name,
            'phone' => '+905321234567',
            'sms_consent' => true,
            'is_active' => true,
            'is_primary' => true,
        ]);

        $this->actingAsRole('reception');

        $response = $this->postJson('/api/v1/appointments', [
            'patient_id' => $patient->id,
            'starts_at' => $this->iso(3, 10),
            'employee_ids' => [$employee->id],
        ])->assertCreated();

        $this->assertDatabaseHas('appointment_reminders', [
            'appointment_id' => $response->json('data.id'),
            'template_code' => 'appointment_confirmation',
            'status' => AppointmentReminder::STATUS_PENDING,
            'dedup_key' => 'appointment_confirmation:'.$response->json('data.id').':+905321234567',
        ]);

        $this->assertDatabaseHas('appointment_reminders', [
            'appointment_id' => $response->json('data.id'),
            'template_code' => 'appointment_reminder',
            'status' => AppointmentReminder::STATUS_PENDING,
            'dedup_key' => 'appointment_reminder:24:'.$response->json('data.id').':+905321234567',
        ]);

        $this->assertDatabaseHas('appointment_reminders', [
            'appointment_id' => $response->json('data.id'),
            'template_code' => 'appointment_reminder',
            'status' => AppointmentReminder::STATUS_PENDING,
            'dedup_key' => 'appointment_reminder:2:'.$response->json('data.id').':+905321234567',
        ]);

        $this->assertSame(3, AppointmentReminder::query()->where('appointment_id', $response->json('data.id'))->count());
    }

    /** Toplu randevu: 4 ayrı kayıt, ortak seri, bağımsız iptal. */
    public function test_bulk_creates_separate_appointments_with_series(): void
    {
        $employee = Employee::factory()->create();
        $patient = Patient::factory()->create();

        $this->actingAsRole('reception');

        $response = $this->postJson('/api/v1/appointments/bulk', [
            'patient_id' => $patient->id,
            'employee_ids' => [$employee->id],
            'slots' => [
                ['starts_at' => $this->iso(4, 10)],
                ['starts_at' => $this->iso(5, 10)],
                ['starts_at' => $this->iso(6, 10)],
                ['starts_at' => $this->iso(7, 10)],
            ],
        ])->assertCreated();

        $this->assertCount(4, $response->json('data'));

        $seriesId = $response->json('data.0.series_id');
        foreach ($response->json('data') as $appointment) {
            $this->assertSame($seriesId, $appointment['series_id']);
        }

        // Birinin iptali diğerlerini etkilemez
        $firstId = $response->json('data.0.id');
        $this->postJson("/api/v1/appointments/{$firstId}/cancel", ['reason' => 'Hasta erteledi'])->assertOk();

        $this->assertSame('cancelled', Appointment::query()->findOrFail($firstId)->status->value);

        $remaining = Appointment::query()
            ->where('series_id', $seriesId)
            ->where('status', 'scheduled')
            ->count();

        $this->assertSame(3, $remaining);
    }

    /** Toplu randevuda çakışma: override yoksa HİÇBİRİ kaydedilmez. */
    public function test_bulk_with_conflict_creates_nothing(): void
    {
        $employee = Employee::factory()->create();
        $patient = Patient::factory()->create();

        Appointment::query()->create([
            'patient_id' => $patient->id,
            'start_at' => now()->addDays(5)->setTime(10, 0),
            'end_at' => now()->addDays(5)->setTime(11, 0),
            'status' => 'scheduled',
            'location_type' => 'center',
        ])->employees()->sync([$employee->id]);

        $this->actingAsRole('reception');

        $this->postJson('/api/v1/appointments/bulk', [
            'patient_id' => Patient::factory()->create()->id,
            'employee_ids' => [$employee->id],
            'slots' => [
                ['starts_at' => $this->iso(5, 10)],
                ['starts_at' => $this->iso(6, 10)],
            ],
        ])->assertStatus(409);

        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_restricted_patient_requires_confirmation_for_appointment(): void
    {
        $employee = Employee::factory()->create();
        $patient = Patient::factory()->restricted('Geçmişte sorun çıkardı')->create();

        $this->actingAsRole('reception');

        $payload = [
            'patient_id' => $patient->id,
            'starts_at' => $this->iso(2, 14),
            'employee_ids' => [$employee->id],
        ];

        $this->postJson('/api/v1/appointments', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('patient_id')
            ->assertJsonPath('errors.patient_id.0', 'Bu hasta “İşlem yapılmayacak” olarak işaretlenmiş. Yine de randevu oluşturmak istediğinize emin misiniz?');

        $this->assertDatabaseCount('appointments', 0);

        $this->postJson('/api/v1/appointments', $payload + ['confirm_restricted' => true])
            ->assertCreated();

        $audit = AuditLog::query()->where('action', 'appointments.create')->latest('id')->firstOrFail();
        $this->assertTrue($audit->metadata['metadata']['restricted_patient_acknowledged']);

        $this->postJson('/api/v1/appointments/bulk', [
            'patient_id' => $patient->id,
            'employee_ids' => [$employee->id],
            'slots' => [['starts_at' => $this->iso(3, 10)]],
        ])->assertUnprocessable()->assertJsonValidationErrors('patient_id');
    }

    public function test_appointment_with_transport_creates_assignment(): void
    {
        $employee = Employee::factory()->create();
        $driver = Driver::factory()->create();
        $vehicle = Vehicle::factory()->create();

        $this->actingAsRole('reception');

        $response = $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(2, 14),
            'employee_ids' => [$employee->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => $driver->id,
                'vehicle_id' => $vehicle->id,
                'travel_minutes' => 30,
                'return_required' => true,
                'return_minutes' => 30,
            ],
        ])->assertCreated();

        $this->assertDatabaseHas('transport_assignments', [
            'appointment_id' => $response->json('data.id'),
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
        ]);
    }
}
