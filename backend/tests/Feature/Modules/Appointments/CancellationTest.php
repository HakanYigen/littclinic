<?php

namespace Tests\Feature\Modules\Appointments;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentReminder;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Employee;
use App\Shared\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Gün İçinde İptal Edilen Randevuların Görsel Olarak İşaretlenmesi"
 * modülünün iş kuralları + kabul kriterleri.
 */
class CancellationTest extends TestCase
{
    use RefreshDatabase;

    private function iso(int $dayOffset, int $hour, int $minute = 0): string
    {
        return now()->addDays($dayOffset)->setTime($hour, $minute)->toIso8601String();
    }

    private function makeAppointment(Employee $employee, int $dayOffset = 2): Appointment
    {
        $appointment = Appointment::query()->create([
            'patient_id' => Patient::factory()->create()->id,
            'start_at' => now()->addDays($dayOffset)->setTime(14, 0),
            'end_at' => now()->addDays($dayOffset)->setTime(15, 0),
            'status' => 'scheduled',
            'location_type' => 'center',
        ]);

        $appointment->employees()->sync([$employee->id]);

        return $appointment;
    }

    /** Kriter 1-2-3: kayıt silinmez; iptal bilgileri kaydedilir. */
    public function test_cancel_keeps_record_with_cancellation_details(): void
    {
        $this->actingAsRole('reception');

        $appointment = $this->makeAppointment(Employee::factory()->create());

        $this->postJson("/api/v1/appointments/{$appointment->id}/cancel", [
            'reason' => 'Hasta ertelemek istedi',
            'notes' => 'Yarın aranacak',
        ])->assertOk();

        // Takvimde görünmeye devam eder (kayıt silinmez)
        $this->getJson('/api/v1/appointments?date='.now()->addDays(2)->toDateString())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status.value', 'cancelled');

        $this->assertDatabaseHas('appointment_cancellations', [
            'appointment_id' => $appointment->id,
            'reason' => 'Hasta ertelemek istedi',
            'notes' => 'Yarın aranacak',
        ]);

        $this->assertDatabaseHas('appointment_status_history', [
            'appointment_id' => $appointment->id,
            'from_status' => 'scheduled',
            'to_status' => 'cancelled',
        ]);
    }

    /** Kriter 5: iptal edilen randevu için hatırlatma gönderilmez. */
    public function test_cancel_cancels_pending_reminders(): void
    {
        $this->actingAsRole('reception');

        $employee = Employee::factory()->create();
        $appointment = $this->makeAppointment($employee);

        $appointment->reminders()->create([
            'channel' => 'sms',
            'send_at' => now()->addHours(20),
            'status' => AppointmentReminder::STATUS_PENDING,
            'dedup_key' => 'appointment_reminder:'.$appointment->id.':+905321234567',
        ]);

        $this->postJson("/api/v1/appointments/{$appointment->id}/cancel", ['reason' => 'x'])->assertOk();

        $this->assertDatabaseHas('appointment_reminders', [
            'appointment_id' => $appointment->id,
            'status' => AppointmentReminder::STATUS_CANCELLED,
        ]);
    }

    /** İptal nedeni zorunluluğu işletme ayarından yönetilir. */
    public function test_cancel_reason_required_setting(): void
    {
        Setting::set('appointments.cancel_reason_required', true);

        $this->actingAsRole('reception');

        $appointment = $this->makeAppointment(Employee::factory()->create());

        $this->postJson("/api/v1/appointments/{$appointment->id}/cancel", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->postJson("/api/v1/appointments/{$appointment->id}/cancel", ['reason' => 'Hasta talebi'])
            ->assertOk();
    }

    public function test_completed_appointment_cannot_be_cancelled(): void
    {
        $this->actingAsRole('reception');

        $appointment = $this->makeAppointment(Employee::factory()->create());
        $this->postJson("/api/v1/appointments/{$appointment->id}/complete")->assertOk();

        $this->postJson("/api/v1/appointments/{$appointment->id}/cancel", ['reason' => 'x'])
            ->assertUnprocessable();
    }

    /** Kriter 6-8: yeniden aktifleştirme + çakışma kontrolü. */
    public function test_reactivate_restores_status_and_audits(): void
    {
        $this->actingAsRole('reception');

        $appointment = $this->makeAppointment(Employee::factory()->create());

        $this->postJson("/api/v1/appointments/{$appointment->id}/cancel", ['reason' => 'x'])->assertOk();
        $this->postJson("/api/v1/appointments/{$appointment->id}/reactivate")->assertOk();

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'status' => 'scheduled',
        ]);

        $this->assertDatabaseHas('appointment_status_history', [
            'appointment_id' => $appointment->id,
            'from_status' => 'cancelled',
            'to_status' => 'scheduled',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'appointments.reactivate',
            'subject_id' => $appointment->id,
        ]);
    }

    public function test_reactivate_with_conflict_returns_alternatives(): void
    {
        $this->actingAsRole('reception');

        $employee = Employee::factory()->create();
        $cancelled = $this->makeAppointment($employee);

        $this->postJson("/api/v1/appointments/{$cancelled->id}/cancel", ['reason' => 'x'])->assertOk();

        // Aynı saate başka bir randevu oluşturuldu
        $this->makeAppointment($employee, 2);

        $response = $this->postJson("/api/v1/appointments/{$cancelled->id}/reactivate")->assertStatus(409);

        $response->assertJsonStructure(['conflicts', 'alternatives']);
        $this->assertNotEmpty($response->json('alternatives'));
    }

    public function test_reactivate_with_override_requires_permission_and_reason(): void
    {
        $this->actingAsRole('business_admin');

        $employee = Employee::factory()->create();
        $cancelled = $this->makeAppointment($employee);

        $this->postJson("/api/v1/appointments/{$cancelled->id}/cancel", ['reason' => 'x'])->assertOk();
        $this->makeAppointment($employee, 2);

        $this->postJson("/api/v1/appointments/{$cancelled->id}/reactivate", [
            'override' => true,
        ])->assertUnprocessable();

        $this->postJson("/api/v1/appointments/{$cancelled->id}/reactivate", [
            'override' => true,
            'override_reason' => 'Acil hasta',
        ])->assertOk();

        $this->assertDatabaseHas('conflict_overrides', [
            'appointment_id' => $cancelled->id,
            'reason' => 'Acil hasta',
        ]);
    }

    public function test_reactivate_only_works_for_cancelled(): void
    {
        $this->actingAsRole('reception');

        $appointment = $this->makeAppointment(Employee::factory()->create());

        $this->postJson("/api/v1/appointments/{$appointment->id}/reactivate")
            ->assertUnprocessable();
    }

    public function test_no_show_does_not_block_new_appointment(): void
    {
        $employee = Employee::factory()->create();

        $noShow = $this->makeAppointment($employee, 2);
        $noShow->forceFill(['status' => 'no_show'])->save();

        $this->actingAsRole('reception');

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(2, 14),
            'employee_ids' => [$employee->id],
        ])->assertCreated();
    }

    public function test_status_transitions_are_validated(): void
    {
        $this->actingAsRole('reception');

        $appointment = $this->makeAppointment(Employee::factory()->create());

        // scheduled → confirmed → completed geçerli
        $this->postJson("/api/v1/appointments/{$appointment->id}/confirm")->assertOk();
        $this->postJson("/api/v1/appointments/{$appointment->id}/complete")->assertOk();

        // completed → complete tekrar GEÇERSİZ
        $this->postJson("/api/v1/appointments/{$appointment->id}/complete")->assertUnprocessable();
    }
}
