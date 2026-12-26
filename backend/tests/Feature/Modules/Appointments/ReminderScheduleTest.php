<?php

namespace Tests\Feature\Modules\Appointments;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentReminder;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use App\Shared\Models\Setting;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReminderScheduleTest extends TestCase
{
    use RefreshDatabase;

    private function local(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, 'Europe/Istanbul');
    }

    /**
     * @return array{0: Patient, 1: Employee}
     */
    private function makePatientAndEmployee(): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('slug', 'reception')->firstOrFail());
        Sanctum::actingAs($user);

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

        return [$patient, $employee];
    }

    private function createAppointment(Patient $patient, Employee $employee, string $localStart): int
    {
        return $this->postJson('/api/v1/appointments', [
            'patient_id' => $patient->id,
            'starts_at' => $this->local($localStart)->toIso8601String(),
            'employee_ids' => [$employee->id],
        ])->assertCreated()->json('data.id');
    }

    private function localTime(AppointmentReminder $reminder, string $timezone = 'Europe/Istanbul'): string
    {
        return $reminder->send_at->setTimezone($timezone)->format('Y-m-d H:i');
    }

    public function test_two_reminders_and_confirmation_are_created(): void
    {
        $this->travelTo($this->local('2026-12-15 10:00:00'));

        [$patient, $employee] = $this->makePatientAndEmployee();
        $id = $this->createAppointment($patient, $employee, '2026-12-18 14:00:00');

        $rows = AppointmentReminder::query()->where('appointment_id', $id)->get()->keyBy('dedup_key');

        $this->assertCount(3, $rows, $rows->keys()->implode(' | '));
        $this->assertSame('2026-12-15 10:00', $this->localTime($rows["appointment_confirmation:{$id}:+905321234567"]));
        $this->assertSame('appointment_confirmation', $rows["appointment_confirmation:{$id}:+905321234567"]->template_code);
        $this->assertSame('2026-12-17 14:00', $this->localTime($rows["appointment_reminder:24:{$id}:+905321234567"]));
        $this->assertSame('2026-12-18 12:00', $this->localTime($rows["appointment_reminder:2:{$id}:+905321234567"]));
    }

    public function test_early_morning_reminder_is_shifted_to_window_shift(): void
    {
        $this->travelTo($this->local('2026-12-15 10:00:00'));

        [$patient, $employee] = $this->makePatientAndEmployee();
        $id = $this->createAppointment($patient, $employee, '2026-12-18 10:00:00');

        $twoHour = AppointmentReminder::query()
            ->where('dedup_key', "appointment_reminder:2:{$id}:+905321234567")
            ->firstOrFail();

        // 08:00 pencere dışı → 09:30 (randevuya 30 dk kala, izin verilir)
        $this->assertSame('2026-12-18 09:30', $this->localTime($twoHour));
    }

    public function test_reminder_with_less_than_min_lead_is_skipped(): void
    {
        $this->travelTo($this->local('2026-12-15 10:00:00'));

        [$patient, $employee] = $this->makePatientAndEmployee();
        $id = $this->createAppointment($patient, $employee, '2026-12-18 09:30:00');

        $this->assertDatabaseMissing('appointment_reminders', [
            'dedup_key' => "appointment_reminder:2:{$id}:+905321234567",
        ]);
        $this->assertDatabaseHas('appointment_reminders', [
            'dedup_key' => "appointment_reminder:24:{$id}:+905321234567",
        ]);
    }

    public function test_confirmation_outside_window_is_sent_next_morning(): void
    {
        $this->travelTo($this->local('2026-12-15 21:00:00'));

        [$patient, $employee] = $this->makePatientAndEmployee();
        $id = $this->createAppointment($patient, $employee, '2026-12-18 14:00:00');

        $confirmation = AppointmentReminder::query()
            ->where('dedup_key', "appointment_confirmation:{$id}:+905321234567")
            ->firstOrFail();

        $this->assertSame('2026-12-16 09:30', $this->localTime($confirmation));
    }

    public function test_reschedule_updates_reminders_without_duplicating(): void
    {
        $this->travelTo($this->local('2026-12-15 10:00:00'));

        [$patient, $employee] = $this->makePatientAndEmployee();
        $id = $this->createAppointment($patient, $employee, '2026-12-18 14:00:00');

        $this->patchJson("/api/v1/appointments/{$id}", [
            'starts_at' => $this->local('2026-12-19 15:00:00')->toIso8601String(),
            'employee_ids' => [$employee->id],
        ])->assertOk();

        $rows = AppointmentReminder::query()->where('appointment_id', $id)->get()->keyBy('dedup_key');

        $this->assertCount(3, $rows);
        $this->assertSame('2026-12-18 15:00', $this->localTime($rows["appointment_reminder:24:{$id}:+905321234567"]));
        $this->assertSame('2026-12-19 13:00', $this->localTime($rows["appointment_reminder:2:{$id}:+905321234567"]));
        $this->assertSame(AppointmentReminder::STATUS_PENDING, $rows["appointment_reminder:24:{$id}:+905321234567"]->status);
    }

    public function test_multiple_reminder_hours_come_from_setting(): void
    {
        $this->travelTo($this->local('2026-12-15 10:00:00'));
        Setting::set('notifications.reminder_hours_before', '24,2');

        [$patient, $employee] = $this->makePatientAndEmployee();
        $id = $this->createAppointment($patient, $employee, '2026-12-18 14:00:00');

        $this->assertSame(2, AppointmentReminder::query()
            ->where('appointment_id', $id)
            ->where('template_code', 'appointment_reminder')
            ->count());
        $this->assertNotNull(Appointment::query()->find($id));
    }
}
