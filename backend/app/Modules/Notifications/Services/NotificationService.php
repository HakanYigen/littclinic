<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Appointments\Enums\AppointmentStatus;
use App\Modules\Appointments\Models\AppointmentReminder;
use App\Modules\Notifications\Contracts\SmsProviderInterface;
use App\Modules\Notifications\Contracts\WhatsAppProviderInterface;
use App\Modules\Notifications\Dtos\SmsMessage;
use App\Modules\Notifications\Exceptions\NotConfiguredException;
use App\Modules\Notifications\Exceptions\SmsProviderException;
use App\Modules\Notifications\Jobs\SendNotificationJob;
use App\Modules\Notifications\Models\NotificationJob;
use App\Modules\Notifications\Models\NotificationLog;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Shared\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Bildirim orkestrasyonu:
 * - Randevu hatırlatmalarını izin kontrolünden geçirerek kuyruğa alır.
 * - Gönderimi sağlayıcı bağımsız yürütür; 202 "kabul" teslimat değildir.
 * - Aynı hatırlatma aynı numaraya İKİ KEZ gitmez (dedup_key unique).
 * - Credentials yoksa açıkça "not configured" kaydedilir; canlı gönderim iddia edilmez.
 */
class NotificationService
{
    public function __construct(
        private readonly NotificationTemplateRenderer $renderer,
        private readonly SmsProviderInterface $sms,
        private readonly WhatsAppProviderInterface $whatsapp,
    ) {}

    /**
     * Hatırlatmayı kuyruğa alır; mükerrer ise null döner.
     */
    public function queueReminderNotification(AppointmentReminder $reminder): ?NotificationJob
    {
        $appointment = $reminder->appointment;

        if (! $appointment) {
            return null;
        }

        if ($appointment->status === AppointmentStatus::Cancelled) {
            $reminder->forceFill(['status' => 'cancelled', 'error' => 'Randevu iptal edildi'])->save();

            return null;
        }

        $channel = $reminder->channel ?: 'sms';
        $consentColumn = $channel === 'whatsapp' ? 'whatsapp_consent' : 'sms_consent';

        // Gönderim anında izin yeniden kontrol edilir (KVKK / Modül 2 kural 4).
        $contact = $appointment->patient?->contacts()
            ->where('phone', $reminder->recipient_phone)
            ->where('is_active', true)
            ->where($consentColumn, true)
            ->first();

        if (! $contact) {
            $reminder->forceFill([
                'status' => 'cancelled',
                'error' => 'Alıcı izni yok veya iletişim kaydı pasif',
            ])->save();

            return null;
        }

        $template = NotificationTemplate::query()
            ->where('code', $reminder->template_code ?: 'appointment_reminder')
            ->where('channel', $channel)
            ->where('is_active', true)
            ->first();

        if (! $template) {
            return null;
        }

        $timezone = config('littclinic.timezone', 'Europe/Istanbul');

        $variables = [
            'patient_name' => $appointment->patient->full_name,
            'appointment_date' => $appointment->start_at->setTimezone($timezone)->format('d.m.Y'),
            'appointment_time' => $appointment->start_at->setTimezone($timezone)->format('H:i'),
            'clinic_name' => (string) Setting::get('site.clinic_name', 'LittClinic'),
        ];

        try {
            $body = $this->renderer->render($template, $variables);
        } catch (\Throwable $exception) {
            $reminder->forceFill(['status' => 'failed', 'error' => 'Şablon hatası: '.$exception->getMessage()])->save();

            return null;
        }

        $job = NotificationJob::query()->firstOrCreate(
            ['dedup_key' => $reminder->dedup_key],
            [
                'channel' => $channel,
                'template_id' => $template->id,
                'appointment_reminder_id' => $reminder->id,
                'recipient_phone' => $reminder->recipient_phone,
                'recipient_name' => $reminder->recipient_name,
                'payload' => $variables,
                'rendered_body' => $body,
                'status' => NotificationJob::STATUS_QUEUED,
                'scheduled_at' => $reminder->send_at,
            ],
        );

        return $job->wasRecentlyCreated ? $job : null;
    }

    /**
     * Zamanı gelmiş bekleyen hatırlatmaları kuyruğa alır.
     */
    public function dispatchDueReminders(): int
    {
        $reminders = AppointmentReminder::query()
            ->where('status', AppointmentReminder::STATUS_PENDING)
            ->whereNotNull('send_at')
            ->where('send_at', '<=', now())
            ->whereNotNull('recipient_phone')
            ->with(['appointment.patient'])
            ->orderBy('send_at')
            ->limit(100)
            ->get();

        $count = 0;

        foreach ($reminders as $reminder) {
            $job = $this->queueReminderNotification($reminder);

            if ($job) {
                SendNotificationJob::dispatch($job->id);
                $count++;
            }
        }

        return $count;
    }

    public function process(NotificationJob $notificationJob): void
    {
        /** @var NotificationJob|null $job */
        $job = NotificationJob::query()
            ->with(['reminder.appointment.patient'])
            ->find($notificationJob->id);

        if (! $job || $job->status !== NotificationJob::STATUS_QUEUED) {
            return;
        }

        $job->forceFill([
            'status' => NotificationJob::STATUS_PROCESSING,
            'attempts' => $job->attempts + 1,
        ])->save();

        $reminder = $job->reminder;

        if ($reminder?->appointment?->status === AppointmentStatus::Cancelled) {
            $this->cancel($job, 'Randevu iptal edildi');

            return;
        }

        $channel = $job->channel ?: 'sms';

        if ($reminder) {
            $consentColumn = $channel === 'whatsapp' ? 'whatsapp_consent' : 'sms_consent';

            $contactExists = $reminder->appointment->patient->contacts()
                ->where('phone', $reminder->recipient_phone)
                ->where('is_active', true)
                ->where($consentColumn, true)
                ->exists();

            if (! $contactExists) {
                $this->cancel($job, 'Alıcı izni yok veya iletişim kaydı pasif');

                return;
            }
        }

        if ($channel === 'whatsapp') {
            $this->processWhatsApp($job, $reminder);

            return;
        }

        if (! $this->sms->isConfigured()) {
            $message = 'SMS sağlayıcısı yapılandırılmadı (not configured).';

            $this->writeLog($job, NotificationLog::STATUS_NOT_CONFIGURED, null, 'NOT_CONFIGURED', $message);
            $job->forceFill(['status' => NotificationJob::STATUS_FAILED, 'error_code' => 'NOT_CONFIGURED', 'error_message' => $message])->save();
            $reminder?->forceFill(['status' => 'failed', 'error' => $message])->save();

            return;
        }

        try {
            $result = $this->sms->send(new SmsMessage(
                $job->recipient_phone,
                $job->rendered_body,
                'littclinic-job-'.$job->id,
            ));

            $this->writeLog(
                $job,
                $result->accepted ? NotificationLog::STATUS_ACCEPTED : NotificationLog::STATUS_FAILED,
                $result->providerMessageId,
                $result->errorCode,
                $result->errorMessage(),
                $result->raw,
            );

            if ($result->accepted) {
                $job->forceFill([
                    'status' => NotificationJob::STATUS_SENT,
                    'provider_message_id' => $result->providerMessageId,
                    'sent_at' => now(),
                    'error_code' => null,
                    'error_message' => null,
                ])->save();

                $reminder?->forceFill(['status' => 'sent', 'sent_at' => now()])->save();

                return;
            }

            $job->forceFill([
                'status' => NotificationJob::STATUS_FAILED,
                'error_code' => $result->errorCode,
                'error_message' => $result->errorMessage(),
            ])->save();
            $reminder?->forceFill(['status' => 'failed', 'error' => $result->errorMessage()])->save();
        } catch (NotConfiguredException $exception) {
            $this->writeLog($job, NotificationLog::STATUS_NOT_CONFIGURED, null, 'NOT_CONFIGURED', $exception->getMessage());
            $job->forceFill(['status' => NotificationJob::STATUS_FAILED, 'error_code' => 'NOT_CONFIGURED', 'error_message' => $exception->getMessage()])->save();
            $reminder?->forceFill(['status' => 'failed', 'error' => $exception->getMessage()])->save();
        } catch (SmsProviderException $exception) {
            $this->writeLog(
                $job,
                NotificationLog::STATUS_FAILED,
                null,
                $exception->errorClass->value,
                $exception->getMessage(),
                $exception->response,
            );

            $maxAttempts = (int) config('notifications.reminders.max_attempts', 3);

            if ($exception->errorClass->isRetryable() && $job->attempts < $maxAttempts) {
                // Queue yeniden deneyecek (backoff); kayıt kuyrukta kalır.
                $job->forceFill([
                    'status' => NotificationJob::STATUS_QUEUED,
                    'error_code' => $exception->errorClass->value,
                    'error_message' => $exception->getMessage(),
                ])->save();

                throw $exception;
            }

            $job->forceFill([
                'status' => NotificationJob::STATUS_FAILED,
                'error_code' => $exception->errorClass->value,
                'error_message' => $exception->getMessage(),
            ])->save();
            $reminder?->forceFill(['status' => 'failed', 'error' => $exception->getMessage()])->save();
        }
    }

    /**
     * WhatsApp Business Platform üzerinden şablon gönderimi.
     * Sağlayıcı yapılandırılmadıysa "not configured" kaydedilir; canlı iddia yok.
     */
    private function processWhatsApp(NotificationJob $job, ?AppointmentReminder $reminder): void
    {
        if (! $this->whatsapp->isConfigured()) {
            $message = 'WhatsApp sağlayıcısı yapılandırılmadı (not configured).';

            $this->writeLog($job, NotificationLog::STATUS_NOT_CONFIGURED, null, 'NOT_CONFIGURED', $message, [], 'whatsapp');
            $job->forceFill(['status' => NotificationJob::STATUS_FAILED, 'error_code' => 'NOT_CONFIGURED', 'error_message' => $message])->save();
            $reminder?->forceFill(['status' => 'failed', 'error' => $message])->save();

            return;
        }

        try {
            $payload = $job->payload ?? [];

            $response = $this->whatsapp->sendTemplate(
                $job->recipient_phone,
                (string) (config('notifications.whatsapp.reminder_template') ?: 'appointment_reminder'),
                [
                    $payload['patient_name'] ?? $job->recipient_name ?? '',
                    $payload['appointment_date'] ?? '',
                    $payload['appointment_time'] ?? '',
                    $payload['clinic_name'] ?? '',
                ],
            );

            $providerId = data_get($response, 'messages.0.id');
            $providerId = is_string($providerId) ? $providerId : null;

            $this->writeLog($job, NotificationLog::STATUS_ACCEPTED, $providerId, null, null, $response, 'whatsapp');

            $job->forceFill([
                'status' => NotificationJob::STATUS_SENT,
                'provider_message_id' => $providerId,
                'sent_at' => now(),
                'error_code' => null,
                'error_message' => null,
            ])->save();

            $reminder?->forceFill(['status' => 'sent', 'sent_at' => now()])->save();
        } catch (NotConfiguredException $exception) {
            $this->writeLog($job, NotificationLog::STATUS_NOT_CONFIGURED, null, 'NOT_CONFIGURED', $exception->getMessage(), [], 'whatsapp');
            $job->forceFill(['status' => NotificationJob::STATUS_FAILED, 'error_code' => 'NOT_CONFIGURED', 'error_message' => $exception->getMessage()])->save();
            $reminder?->forceFill(['status' => 'failed', 'error' => $exception->getMessage()])->save();
        } catch (\Throwable $exception) {
            $message = mb_substr($exception->getMessage(), 0, 250);

            $this->writeLog($job, NotificationLog::STATUS_FAILED, null, 'WHATSAPP_ERROR', $exception->getMessage(), [], 'whatsapp');
            $job->forceFill(['status' => NotificationJob::STATUS_FAILED, 'error_code' => 'WHATSAPP_ERROR', 'error_message' => $message])->save();
            $reminder?->forceFill(['status' => 'failed', 'error' => $message])->save();
        }
    }

    /**
     * Teslimat raporlarını çeker: 202 kabulü teslimat saymaz.
     */
    public function pullDeliveryReports(): int
    {
        if (! $this->sms->isConfigured()) {
            return 0;
        }

        $logs = NotificationLog::query()
            ->where('status', NotificationLog::STATUS_ACCEPTED)
            ->whereNotNull('provider_message_id')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $updated = 0;

        foreach ($logs as $log) {
            if ($log->provider !== $this->sms->code()) {
                continue;
            }

            try {
                $status = $this->sms->deliveryStatus((string) $log->provider_message_id);
            } catch (\Throwable) {
                continue;
            }

            if ($status->status === 'delivered') {
                $log->forceFill([
                    'status' => NotificationLog::STATUS_DELIVERED,
                    'delivered_at' => $status->deliveredAt ? CarbonImmutable::parse($status->deliveredAt) : now(),
                ])->save();
                $updated++;
            } elseif ($status->status === 'not_delivered') {
                $log->forceFill([
                    'status' => NotificationLog::STATUS_FAILED,
                    'error_code' => $status->failReason,
                    'error_message' => 'İletilmedi: '.$status->failReason,
                ])->save();
                $updated++;
            }
        }

        return $updated;
    }

    /**
     * Test gönderimi: yalnızca sağlayıcı yapılandırılmışsa.
     */
    public function sendTest(string $phone, string $body): array
    {
        if (! $this->sms->isConfigured()) {
            throw ValidationException::withMessages([
                'provider' => ['SMS sağlayıcısı yapılandırılmadı (not configured). NETGSM_API_KEY (veya NETGSM_USERNAME + NETGSM_PASSWORD) ve NETGSM_SENDER tanımlanmalı.'],
            ]);
        }

        $result = $this->sms->send(new SmsMessage($phone, $body, 'littclinic-test'));

        if (! $result->accepted) {
            throw ValidationException::withMessages([
                'provider' => [$result->errorMessage() ?? 'Sağlayıcı gönderimi reddetti.'],
            ]);
        }

        return [
            'accepted' => true,
            'provider_message_id' => $result->providerMessageId,
            'note' => '202 kabul = teslimat değildir; teslimat raporu ayrı takip edilir.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return [
            'sms' => [
                'provider' => $this->sms->code(),
                'configured' => $this->sms->isConfigured(),
                'sender_configured' => filled(config('notifications.netgsm.sender')),
            ],
            'whatsapp' => [
                'provider' => $this->whatsapp->code(),
                'configured' => $this->whatsapp->isConfigured(),
            ],
            'templates' => NotificationTemplate::query()->orderBy('code')->get(['id', 'code', 'channel', 'name', 'is_active']),
        ];
    }

    private function cancel(NotificationJob $job, string $reason): void
    {
        $job->forceFill([
            'status' => NotificationJob::STATUS_CANCELLED,
            'error_code' => 'CANCELLED',
            'error_message' => $reason,
        ])->save();

        $job->reminder?->forceFill(['status' => 'cancelled', 'error' => $reason])->save();
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function writeLog(
        NotificationJob $job,
        string $status,
        ?string $providerMessageId,
        ?string $errorCode,
        ?string $errorMessage,
        array $response = [],
        ?string $provider = null,
    ): NotificationLog {
        return NotificationLog::query()->create([
            'notification_job_id' => $job->id,
            'channel' => $job->channel,
            'provider' => $provider ?? $this->sms->code(),
            'provider_message_id' => $providerMessageId,
            'status' => $status,
            'error_code' => $errorCode,
            'error_message' => $errorMessage !== null ? mb_substr($errorMessage, 0, 500) : null,
            // Alıcı numarası maskelenerek saklanır (KVKK: loglarda tam numara tutma).
            'request_payload' => [
                'to' => $this->maskPhone($job->recipient_phone),
                'reference' => 'littclinic-job-'.$job->id,
            ],
            'response_payload' => $response,
            'sent_at' => now(),
        ]);
    }

    private function maskPhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }

        return mb_substr($phone, 0, 4).'***'.mb_substr($phone, -2);
    }
}
