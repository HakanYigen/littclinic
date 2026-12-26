<?php

namespace Tests\Feature\Modules\Notifications;

use App\Modules\Appointments\Models\AppointmentReminder;
use App\Modules\Notifications\Contracts\WhatsAppProviderInterface;
use App\Modules\Notifications\Models\NotificationJob;
use App\Modules\Notifications\Models\NotificationLog;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\NotificationsDefaultsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_reminders_use_whatsapp_when_configured_and_consented(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, NotificationsDefaultsSeeder::class]);

        $fake = new class implements WhatsAppProviderInterface
        {
            public array $sent = [];

            public function code(): string
            {
                return 'whatsapp';
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function sendTemplate(string $to, string $templateName, array $parameters): array
            {
                $this->sent[] = compact('to', 'templateName', 'parameters');

                return ['messages' => [['id' => 'wamid.test-1']]];
            }
        };

        $this->app->instance(WhatsAppProviderInterface::class, $fake);

        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Europe/Istanbul'));

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('slug', 'reception')->firstOrFail());
        Sanctum::actingAs($user);

        $employee = Employee::factory()->create();
        $patient = Patient::factory()->create();

        $patient->contacts()->create([
            'relation' => 'self',
            'name' => $patient->full_name,
            'phone' => '+905321234567',
            'sms_consent' => false,
            'whatsapp_consent' => true,
            'is_active' => true,
            'is_primary' => true,
        ]);

        $id = $this->postJson('/api/v1/appointments', [
            'patient_id' => $patient->id,
            'starts_at' => CarbonImmutable::parse('2026-12-18 14:00:00', 'Europe/Istanbul')->toIso8601String(),
            'employee_ids' => [$employee->id],
        ])->assertCreated()->json('data.id');

        $reminders = AppointmentReminder::query()
            ->where('appointment_id', $id)
            ->where('template_code', 'appointment_reminder')
            ->get();

        $this->assertCount(2, $reminders);
        $this->assertSame(['whatsapp'], $reminders->pluck('channel')->unique()->values()->all());

        // SMS izni olmadığı için SMS onay kaydı oluşturulmaz.
        $this->assertDatabaseMissing('appointment_reminders', [
            'appointment_id' => $id,
            'template_code' => 'appointment_confirmation',
        ]);

        $reminders->first()->forceFill(['send_at' => now()->subMinute()])->save();

        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $this->assertCount(1, $fake->sent);
        $this->assertSame('+905321234567', $fake->sent[0]['to']);
        $this->assertSame('appointment_reminder', $fake->sent[0]['templateName']);

        $job = NotificationJob::query()->firstOrFail();
        $this->assertSame('whatsapp', $job->channel);
        $this->assertSame(NotificationJob::STATUS_SENT, $job->status);
        $this->assertSame('wamid.test-1', $job->provider_message_id);

        $log = NotificationLog::query()->firstOrFail();
        $this->assertSame('whatsapp', $log->provider);
        $this->assertSame(NotificationLog::STATUS_ACCEPTED, $log->status);
    }

    public function test_whatsapp_falls_back_to_sms_when_provider_not_configured(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, NotificationsDefaultsSeeder::class]);
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Europe/Istanbul'));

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
            'whatsapp_consent' => true,
            'is_active' => true,
            'is_primary' => true,
        ]);

        $id = $this->postJson('/api/v1/appointments', [
            'patient_id' => $patient->id,
            'starts_at' => CarbonImmutable::parse('2026-12-18 14:00:00', 'Europe/Istanbul')->toIso8601String(),
            'employee_ids' => [$employee->id],
        ])->assertCreated()->json('data.id');

        $this->assertSame(['sms'], AppointmentReminder::query()
            ->where('appointment_id', $id)
            ->where('template_code', 'appointment_reminder')
            ->pluck('channel')
            ->unique()
            ->values()
            ->all());
    }
}
