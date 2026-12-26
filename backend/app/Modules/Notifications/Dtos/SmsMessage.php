<?php

namespace App\Modules\Notifications\Dtos;

final class SmsMessage
{
    public function __construct(
        public readonly string $to,
        public readonly string $body,
        public readonly ?string $referenceId = null,
    ) {}
}
