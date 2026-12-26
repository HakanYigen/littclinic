<?php

namespace Tests\Support;

use App\Modules\Notifications\Contracts\SmsProviderInterface;
use App\Modules\Notifications\Dtos\SmsDeliveryStatus;
use App\Modules\Notifications\Dtos\SmsMessage;
use App\Modules\Notifications\Dtos\SmsSendResult;
use App\Modules\Notifications\Enums\SmsErrorClass;
use Throwable;

/**
 * Testler için sahte SMS sağlayıcı: gerçek SMS GÖNDERMEZ.
 */
class FakeSmsProvider implements SmsProviderInterface
{
    /** @var array<int, SmsMessage> */
    public array $sent = [];

    public bool $configured = true;

    public ?SmsSendResult $nextResult = null;

    public ?Throwable $nextException = null;

    /** @var array<string, SmsDeliveryStatus> */
    public array $deliveryStatuses = [];

    public function code(): string
    {
        return 'fake';
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function send(SmsMessage $message): SmsSendResult
    {
        $this->sent[] = $message;

        if ($this->nextException) {
            throw $this->nextException;
        }

        return $this->nextResult ?? new SmsSendResult(
            true,
            'FAKE-'.count($this->sent),
            'QUEUED',
            null,
            SmsErrorClass::Unknown,
            ['code' => 'FAKE_OK'],
        );
    }

    public function deliveryStatus(string $providerMessageId): SmsDeliveryStatus
    {
        return $this->deliveryStatuses[$providerMessageId] ?? new SmsDeliveryStatus('pending');
    }
}
