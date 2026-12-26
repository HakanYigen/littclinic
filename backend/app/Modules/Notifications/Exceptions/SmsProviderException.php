<?php

namespace App\Modules\Notifications\Exceptions;

use App\Modules\Notifications\Enums\SmsErrorClass;
use RuntimeException;

class SmsProviderException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $response
     */
    public function __construct(
        public readonly SmsErrorClass $errorClass,
        string $message,
        public readonly ?string $errorCode = null,
        public readonly array $response = [],
    ) {
        parent::__construct($message);
    }
}
