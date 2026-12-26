<?php

namespace App\Modules\Notifications\Providers;

use App\Modules\Notifications\Contracts\SmsProviderInterface;
use App\Modules\Notifications\Dtos\SmsDeliveryStatus;
use App\Modules\Notifications\Dtos\SmsMessage;
use App\Modules\Notifications\Dtos\SmsSendResult;
use App\Modules\Notifications\Enums\SmsErrorClass;
use App\Modules\Notifications\Exceptions\NotConfiguredException;

/**
 * Netgsm SMS API v3 adaptörü.
 *
 * 202 yanıtı "görev oluşturuldu" demektir; TESLİMAT anlamına GELMEZ.
 * Teslimat ayrıca GET /report ile takip edilir (deliveryStatus).
 */
final class NetgsmSmsProvider implements SmsProviderInterface
{
    public function __construct(
        private readonly NetgsmClient $client,
        private readonly ?string $sender,
    ) {}

    public function code(): string
    {
        return 'netgsm';
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured() && filled($this->sender);
    }

    public function send(SmsMessage $message): SmsSendResult
    {
        if (! $this->isConfigured()) {
            throw NotConfiguredException::forProvider('Netgsm');
        }

        $body = [
            'sender' => $this->sender,
            'messages' => [
                ['text' => $message->body, 'recipient' => $message->to],
            ],
            // Türkçe karakterler korunur; şablon uzunluğu 800 karakterle sınırlı.
            'encoding' => 'TURKISH',
        ];

        if ($message->referenceId !== null) {
            $body['referenceId'] = $message->referenceId;
        }

        $result = $this->client->send($body);

        return $this->mapSendResponse($result['status'], $result['json']);
    }

    public function deliveryStatus(string $providerMessageId): SmsDeliveryStatus
    {
        if (! $this->isConfigured()) {
            throw NotConfiguredException::forProvider('Netgsm');
        }

        $result = $this->client->report($providerMessageId);

        $reports = $result['json']['reports'] ?? [];

        // Tek alıcılı istek gönderdiğimiz için jobId eşleşmesi yeterli.
        $match = collect($reports)->firstWhere('jobId', $providerMessageId) ?? collect($reports)->first();

        if (! $match) {
            return new SmsDeliveryStatus('pending');
        }

        return match ($match['status'] ?? null) {
            'DELIVERED' => new SmsDeliveryStatus('delivered', null, $match['deliveredAt'] ?? null),
            'NOT_DELIVERED' => new SmsDeliveryStatus('not_delivered', $match['failReason'] ?? null),
            default => new SmsDeliveryStatus('pending'),
        };
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function mapSendResponse(int $status, array $json): SmsSendResult
    {
        $providerCode = $json['code'] ?? null;
        $jobId = isset($json['jobId']) ? (string) $json['jobId'] : null;

        if ($status === 202) {
            $accepted = (int) ($json['accepted'] ?? 0);
            $reason = $json['rejectedItems'][0]['reason'] ?? null;

            if ($accepted > 0) {
                return new SmsSendResult(true, $jobId, $json['status'] ?? null, null, SmsErrorClass::Unknown, $json);
            }

            return new SmsSendResult(false, $jobId, $json['status'] ?? null, $reason, $this->classifyRejected($reason), $json);
        }

        $errorClass = match ($status) {
            400 => $this->classifyRejected($json['rejectedItems'][0]['reason'] ?? null),
            401, 403 => SmsErrorClass::Auth,
            422 => match ($providerCode) {
                'REJECTED_HEADER' => SmsErrorClass::InvalidSender,
                'NO_DELIVERABLE_MESSAGES' => SmsErrorClass::InvalidNumber,
                default => SmsErrorClass::Unknown,
            },
            429 => SmsErrorClass::Limit,
            500, 503 => SmsErrorClass::Transient,
            default => SmsErrorClass::Unknown,
        };

        return new SmsSendResult(
            false,
            $jobId,
            null,
            $providerCode ?? ('HTTP_'.$status),
            $errorClass,
            $json,
        );
    }

    private function classifyRejected(?string $reason): SmsErrorClass
    {
        return match ($reason) {
            'INVALID_RECIPIENT', 'NO_INTERNATIONAL_PERMISSION' => SmsErrorClass::InvalidNumber,
            default => SmsErrorClass::Unknown,
        };
    }
}
