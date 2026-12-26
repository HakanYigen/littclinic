<?php

namespace Tests\Feature\Modules\Notifications;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentReminder;
use App\Modules\Notifications\Contracts\SmsProviderInterface;
use App\Modules\Notifications\Dtos\SmsDeliveryStatus;
use App\Modules\Notifications\Dtos\SmsSendResult;
use App\Modules\Notifications\Enums\SmsErrorClass;
use App\Modules\Notifications\Exceptions\SmsProviderException;
use App\Modules\Notifications\Models\NotificationJob;
use App\Modules\Notifications\Models\NotificationLog;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Notifications\Services\NotificationTemplateRenderer;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Employee;
use Database\Seeders\NotificationsDefaultsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeSmsProvider;
use Tests\TestCase;

/**
 * FAZ 8: sağlayıcı bağımsız SMS, izin kontrolü, mükerrer gönderim engeli,
 * 202 ≠ teslimat, not configured davranışı.
 */
class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private FakeSmsProvider $fake;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(NotificationsDefaultsSeeder::class);

        $this->fake = new FakeSmsProvider;
        $this->app->instance(SmsProviderInterface::class, $this->fake);
    }

    private function makeReminder(array $appointmentOverrides = [], array $contactOverrides = []): AppointmentReminder
    {
        $patient = Patient::factory()->create();

        $patient->contacts()->create(array_merge([
            'relation' => 'self',
            'name' => $patient->full_name,
            'phone' => '+905321234567',
            'sms_consent' => true,
            'is_active' => true,
            'is_primary' => true,
        ], $contactOverrides));

        $appointment = Appointment::query()->create(array_merge([
            'patient_id' => $patient->id,
            'start_at' => now()->addDay()->setTime(14, 0),
            'end_at' => now()->addDay()->setTime(15, 0),
            'status' => 'scheduled',
            'location_type' => 'center',
        ], $appointmentOverrides));

        $appointment->employees()->sync([Employee::factory()->create()->id]);

        return $appointment->reminders()->create([
            'channel' => 'sms',
            'recipient_phone' => '+905321234567',
            'recipient_name' => 'Test Alıcı',
            'send_at' => now()->subMinute(),
            'status' => AppointmentReminder::STATUS_PENDING,
            'dedup_key' => 'appointment_reminder:'.$appointment->id.':+905321234567',
        ]);
    }

    public function test_template_rendering_uses_allowlist_only(): void
    {
        $renderer = app(NotificationTemplateRenderer::class);
        $template = NotificationTemplate::query()->where('code', 'appointment_reminder')->where('channel', 'sms')->firstOrFail();

        $body = $renderer->render($template, [
            'patient_name' => 'Ayşe Yılmaz',
            'appointment_date' => '12.12.2026',
            'appointment_time' => '14:00',
            'clinic_name' => 'LittClinic',
        ]);

        $this->assertStringContainsString('Ayşe Yılmaz', $body);
        $this->assertStringContainsString('12.12.2026', $body);

        // İzin verilmeyen değişken (ör. tahlil sonucu) reddedilir
        $this->expectException(\InvalidArgumentException::class);
        $renderer->render($template, ['lab_result' => 'HGB 12']);
    }

    public function test_confirmation_template_is_used_for_confirmation_reminders(): void
    {
        $reminder = $this->makeReminder();
        $reminder->forceFill([
            'template_code' => 'appointment_confirmation',
            'dedup_key' => 'appointment_confirmation:'.$reminder->appointment_id.':+905321234567',
        ])->save();

        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $body = NotificationJob::query()->firstOrFail()->rendered_body;

        $this->assertStringContainsString('randevunuz olusturuldu', $body);
        $this->assertStringNotContainsString('bulunmaktadir', $body);
    }

    public function test_dispatch_sends_reminder_and_records_accepted_log(): void
    {
        $reminder = $this->makeReminder();

        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $this->assertCount(1, $this->fake->sent);
        $this->assertSame('+905321234567', $this->fake->sent[0]->to);

        $job = NotificationJob::query()->firstOrFail();
        $this->assertSame('sent', $job->status);
        $this->assertSame('FAKE-1', $job->provider_message_id);

        // 202 kabulü log'da "accepted" olarak durur (teslimat değil)
        $this->assertDatabaseHas('notification_logs', [
            'notification_job_id' => $job->id,
            'status' => 'accepted',
            'provider' => 'fake',
            'provider_message_id' => 'FAKE-1',
        ]);

        $this->assertSame('sent', $reminder->fresh()->status);
    }

    public function test_not_configured_is_reported_without_claiming_sms_sent(): void
    {
        $this->fake->configured = false;

        $reminder = $this->makeReminder();

        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $this->assertCount(0, $this->fake->sent);

        $job = NotificationJob::query()->firstOrFail();
        $this->assertSame('failed', $job->status);
        $this->assertSame('NOT_CONFIGURED', $job->error_code);

        $this->assertDatabaseHas('notification_logs', ['notification_job_id' => $job->id, 'status' => 'not_configured']);
        $this->assertSame('failed', $reminder->fresh()->status);
    }

    public function test_permanent_provider_error_marks_job_failed(): void
    {
        $this->fake->nextResult = new SmsSendResult(false, null, null, 'INVALID_RECIPIENT', SmsErrorClass::InvalidNumber, []);

        $reminder = $this->makeReminder();

        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $job = NotificationJob::query()->firstOrFail();
        $this->assertSame('failed', $job->status);
        $this->assertSame('INVALID_RECIPIENT', $job->error_code);
        $this->assertSame('failed', $reminder->fresh()->status);
    }

    public function test_transient_error_keeps_job_for_retry(): void
    {
        $reminder = $this->makeReminder();

        $service = app(NotificationService::class);
        $job = $service->queueReminderNotification($reminder);
        $this->assertNotNull($job);

        $this->fake->nextException = new SmsProviderException(SmsErrorClass::Transient, 'Zaman aşımı');

        try {
            $service->process($job);
            $this->fail('Geçici hatada exception beklenirdi (queue retry).');
        } catch (SmsProviderException $exception) {
            $this->assertSame(SmsErrorClass::Transient, $exception->errorClass);
        }

        $fresh = $job->fresh();
        $this->assertSame('queued', $fresh->status);
        $this->assertSame(1, $fresh->attempts);
    }

    public function test_delivery_report_marks_log_delivered(): void
    {
        $this->makeReminder();
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $this->fake->deliveryStatuses['FAKE-1'] = new SmsDeliveryStatus('delivered', null, now()->toIso8601String());

        $this->artisan('notifications:pull-delivery-reports')->assertSuccessful();

        $log = NotificationLog::query()->firstOrFail();
        $this->assertSame('delivered', $log->status);
        $this->assertNotNull($log->delivered_at);
    }

    public function test_delivery_report_records_failure_reason(): void
    {
        $this->makeReminder();
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $this->fake->deliveryStatuses['FAKE-1'] = new SmsDeliveryStatus('not_delivered', 'INVALID_NUMBER');

        $this->artisan('notifications:pull-delivery-reports')->assertSuccessful();

        $log = NotificationLog::query()->firstOrFail();
        $this->assertSame('failed', $log->status);
        $this->assertSame('INVALID_NUMBER', $log->error_code);
    }

    public function test_same_reminder_is_never_sent_twice(): void
    {
        $reminder = $this->makeReminder();

        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        // Hatırlatma yeniden bekleyen duruma alınsa bile dedup anahtarı ikinci işi engeller
        $reminder->forceFill(['status' => AppointmentReminder::STATUS_PENDING])->save();
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $this->assertSame(1, NotificationJob::query()->count());
        $this->assertCount(1, $this->fake->sent);
    }

    public function test_revoked_consent_blocks_dispatch(): void
    {
        $reminder = $this->makeReminder([], ['sms_consent' => false]);

        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $this->assertCount(0, $this->fake->sent);
        $this->assertSame(0, NotificationJob::query()->count());
        $this->assertSame('cancelled', $reminder->fresh()->status);
    }

    public function test_cancelled_appointment_reminder_is_not_dispatched(): void
    {
        $reminder = $this->makeReminder(['status' => 'cancelled']);

        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $this->assertCount(0, $this->fake->sent);
        $this->assertSame('cancelled', $reminder->fresh()->status);
    }

    public function test_future_reminder_is_not_dispatched(): void
    {
        $reminder = $this->makeReminder();
        $reminder->forceFill(['send_at' => now()->addHour()])->save();

        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $this->assertCount(0, $this->fake->sent);
    }

    public function test_logs_require_permission(): void
    {
        $this->actingAsRole('staff');
        $this->getJson('/api/v1/notifications/logs')->assertForbidden();
        $this->getJson('/api/v1/notifications/status')->assertForbidden();

        // Resepsiyon personeli bildirim geçmişini/durumunu göremez (D-074/D-075)
        $this->actingAsRole('reception');
        $this->getJson('/api/v1/notifications/logs')->assertForbidden();
        $this->getJson('/api/v1/notifications/templates')->assertForbidden();
        $this->getJson('/api/v1/notifications/status')->assertForbidden();

        $this->actingAsRole('business_admin');
        $this->getJson('/api/v1/notifications/logs')->assertOk();
        $this->getJson('/api/v1/notifications/status')->assertOk();
    }

    public function test_template_update_requires_permission_and_valid_variables(): void
    {
        $template = NotificationTemplate::query()->where('channel', 'sms')->firstOrFail();

        $this->actingAsRole('reception');
        $this->patchJson("/api/v1/notifications/templates/{$template->id}", ['body' => 'x'])->assertForbidden();

        $this->actingAsRole('business_admin');

        $this->patchJson("/api/v1/notifications/templates/{$template->id}", [
            'body' => 'Sayin {patient_name}, {lab_result} hazir.',
        ])->assertUnprocessable()->assertJsonValidationErrors('body');

        $this->patchJson("/api/v1/notifications/templates/{$template->id}", [
            'body' => 'Sayin {patient_name}, {appointment_date} saat {appointment_time} randevunuz var. {clinic_name}',
        ])->assertOk();
    }

    public function test_status_reports_configuration_without_secrets(): void
    {
        // Gerçek (yapılandırılmamış) sağlayıcıya dön — .env'de gerçek anahtar
        // olsa bile testler sağlayıcıyı yapılandırılmamış kabul eder.
        config([
            'notifications.netgsm.api_key' => null,
            'notifications.netgsm.username' => null,
            'notifications.netgsm.password' => null,
            'notifications.netgsm.sender' => null,
        ]);
        $this->app->forgetInstance(SmsProviderInterface::class);

        $this->actingAsRole('business_admin');

        $response = $this->getJson('/api/v1/notifications/status')->assertOk();

        // NETGSM_* tanımlı değil → açıkça configured=false
        $this->assertFalse($response->json('data.sms.configured'));
        $this->assertFalse($response->json('data.whatsapp.configured'));

        $json = $response->json('data');
        $this->assertArrayNotHasKey('api_key', $json['sms']);
        $this->assertArrayNotHasKey('token', $json['whatsapp']);
    }

    public function test_test_send_requires_configuration(): void
    {
        config([
            'notifications.netgsm.api_key' => null,
            'notifications.netgsm.username' => null,
            'notifications.netgsm.password' => null,
            'notifications.netgsm.sender' => null,
        ]);
        $this->app->forgetInstance(SmsProviderInterface::class);

        $this->actingAsRole('business_admin');

        $this->postJson('/api/v1/notifications/test', ['phone' => '+905321234567'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('provider');
    }

    public function test_test_send_with_provider(): void
    {
        $this->actingAsRole('business_admin');

        $this->postJson('/api/v1/notifications/test', ['phone' => '+905321234567', 'body' => 'Test'])
            ->assertCreated()
            ->assertJsonPath('data.provider_message_id', 'FAKE-1');

        $this->assertCount(1, $this->fake->sent);
    }
}
