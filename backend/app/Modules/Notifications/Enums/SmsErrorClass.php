<?php

namespace App\Modules\Notifications\Enums;

enum SmsErrorClass: string
{
    case InvalidNumber = 'invalid_number';
    case InvalidSender = 'invalid_sender';
    case Auth = 'auth';
    case Limit = 'limit';
    case Transient = 'transient';
    case Unknown = 'unknown';

    /**
     * Geçici hatalar yeniden denenebilir; diğerleri denenmez.
     */
    public function isRetryable(): bool
    {
        return in_array($this, [self::Limit, self::Transient], true);
    }
}
