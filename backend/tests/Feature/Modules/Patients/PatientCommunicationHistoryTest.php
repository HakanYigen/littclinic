<?php

namespace Tests\Feature\Modules\Patients;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Notifications\Models\NotificationJob;
use App\Modules\Notifications\Models\NotificationLog;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * SMS gönderiminin görünürlüğü: hasta iletişim geçmişi ve randevu detayında
 * hatırlatma durumu. Alıcı numara maskelenir (KVKK).
 */
class PatientCommunicationHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function appointmentWithReminder(Patient $patient): array
    {
        $patient->contacts()->create([
            'relation' => 'self',
            'name' => 'Ayşe Yılmaz',
            'phone' => '+905321234567',
            'is_active' => true,
            'is_primary' => true,
        ]);

        $appointment = Appointment::query()->create([
            'patient_id' => $patient->id,
            'start_at' => now()->addDay()->setTime(14, 0),
            'end_at' => now()->addDay()->setTime(15, 0),
            'status' => 'scheduled',
            'location_type' => 'center',
        ]);

        $reminder = $appointment->reminders()->create([
            'channel' => 'sms',
            'recipient_phone' => '+905321234567',
            'recipient_name' => 'Ayşe Yılmaz',
            'send_at' => now()->addHours(20),
            'status' => 'pending',
            'dedup_key' => 'appointment_reminder:'.$appointment->id.':+905321234567',
        ]);

        $job = NotificationJob::query()->create([
            'channel' => 'sms',
            'appointment_reminder_id' => $reminder->id,
            'recipient_phone' => '+905321234567',
            'recipient_name' => 'Ayşe Yılmaz',
            'dedup_key' => 'test-job-dedup',
            'rendered_body' => 'Sayin Selin, yarin 14:00 randevunuz var.',
            'status' => 'sent',
            'scheduled_at' => now(),
        ]);

        NotificationLog::query()->create([
            'notification_job_id' => $job->id,
            'channel' => 'sms',
            'provider' => 'fake',
            'provider_message_id' => 'FAKE-1',
            'status' => 'accepted',
            'sent_at' => now(),
        ]);

        return [$appointment, $reminder];
    }

    public function test_history_lists_reminders_and_provider_logs_with_masked_phone(): void
    {
        $patient = Patient::factory()->create();
        $this->appointmentWithReminder($patient);

        $this->actingAsRole('reception');

        $this->getJson("/api/v1/patients/{$patient->id}/communication-history")
            ->assertOk()
            ->assertJsonPath('data.reminders.0.status', 'pending')
            ->assertJsonPath('data.reminders.0.recipient', '+905***67')
            ->assertJsonPath('data.reminders.0.recipient_name', 'Ayşe Yılmaz')
            ->assertJsonPath('data.reminders.0.recipient_relationship', 'self')
            ->assertJsonPath('data.logs.0.status', 'accepted')
            ->assertJsonPath('data.logs.0.recipient_name', 'Ayşe Yılmaz')
            ->assertJsonPath('data.logs.0.recipient_relationship', 'self')
            ->assertJsonPath('data.logs.0.provider_message_id', 'FAKE-1')
            ->assertJsonPath('data.logs.0.message', 'Sayin Selin, yarin 14:00 randevunuz var.');
    }

    public function test_history_requires_patients_view_permission(): void
    {
        $patient = Patient::factory()->create();

        Sanctum::actingAs(User::factory()->create()); // rolsüz

        $this->getJson("/api/v1/patients/{$patient->id}/communication-history")->assertForbidden();
    }

    public function test_appointment_detail_includes_reminder_status(): void
    {
        $patient = Patient::factory()->create();
        [$appointment] = $this->appointmentWithReminder($patient);

        $this->actingAsRole('reception');

        $this->getJson("/api/v1/appointments/{$appointment->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.reminders')
            ->assertJsonPath('data.reminders.0.status', 'pending')
            ->assertJsonPath('data.reminders.0.channel', 'sms');
    }
}
