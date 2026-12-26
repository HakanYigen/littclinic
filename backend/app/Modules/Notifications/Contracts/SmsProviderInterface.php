<?php

namespace App\Modules\Notifications\Contracts;

use App\Modules\Notifications\Dtos\SmsDeliveryStatus;
use App\Modules\Notifications\Dtos\SmsMessage;
use App\Modules\Notifications\Dtos\SmsSendResult;

/**
 * Sağlayıcı bağımsız SMS arayüzü. İlk adaptör Netgsm; ileride başka
 * sağlayıcı eklemek randevu/hatırlatma kodunu değiştirmez.
 */
interface SmsProviderInterface
{
    public function code(): string;

    public function isConfigured(): bool;

    public function send(SmsMessage $message): SmsSendResult;

    public function deliveryStatus(string $providerMessageId): SmsDeliveryStatus;
}
