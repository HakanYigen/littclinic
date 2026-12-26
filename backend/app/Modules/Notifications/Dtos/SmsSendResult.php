<?php

namespace App\Modules\Notifications\Dtos;

use App\Modules\Notifications\Enums\SmsErrorClass;

final class SmsSendResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly bool $accepted,
        public readonly ?string $providerMessageId,
        public readonly ?string $providerStatus,
        public readonly ?string $errorCode,
        public readonly SmsErrorClass $errorClass = SmsErrorClass::Unknown,
        public readonly array $raw = [],
    ) {}

    public function errorMessage(): ?string
    {
        if ($this->accepted) {
            return null;
        }

        return $this->errorCode !== null ? 'Sağlayıcı reddi: '.$this->errorCode : 'Sağlayıcı gönderimi reddetti.';
    }
}
