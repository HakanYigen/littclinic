<?php

namespace Tests\Feature\Modules\Patients;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientTimelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_timeline_includes_patient_and_related_appointment_events(): void
    {
        $user = User::factory()->create(['name' => 'Dr. Test']);
        $patient = Patient::factory()->create();

        $appointment = Appointment::query()->create([
            'patient_id' => $patient->id,
            'start_at' => now()->addDay()->setTime(14, 0),
            'end_at' => now()->addDay()->setTime(15, 0),
            'status' => 'scheduled',
            'location_type' => 'center',
        ]);

        AuditLog::query()->create([
            'actor_type' => User::class,
            'actor_id' => $user->id,
            'action' => 'patients.update',
            'subject_type' => Patient::class,
            'subject_id' => $patient->id,
            'metadata' => ['field' => 'email'],
        ]);

        AuditLog::query()->create([
            'actor_type' => User::class,
            'actor_id' => $user->id,
            'action' => 'appointments.create',
            'subject_type' => Appointment::class,
            'subject_id' => $appointment->id,
            'metadata' => [],
        ]);

        $this->actingAsRole('reception');

        $this->getJson("/api/v1/patients/{$patient->id}/timeline")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['action_label' => 'Hasta bilgileri güncellendi'])
            ->assertJsonFragment(['action_label' => 'Randevu oluşturuldu'])
            ->assertJsonFragment(['name' => 'Dr. Test'])
            ->assertJsonFragment(['label' => 'Hasta'])
            ->assertJsonFragment(['label' => 'Randevu']);
    }
}
