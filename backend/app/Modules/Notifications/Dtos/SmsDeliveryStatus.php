<?php

namespace App\Modules\Notifications\Dtos;

final class SmsDeliveryStatus
{
    public function __construct(
        public readonly string $status, // pending|delivered|not_delivered
        public readonly ?string $failReason = null,
        public readonly ?string $deliveredAt = null,
    ) {}
}
