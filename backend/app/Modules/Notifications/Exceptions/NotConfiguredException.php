<?php

namespace App\Modules\Notifications\Exceptions;

use RuntimeException;

class NotConfiguredException extends RuntimeException
{
    public static function forProvider(string $provider): self
    {
        return new self("{$provider} yapılandırılmadı (not configured). Gerekli bilgiler yönetim .env dosyasına eklenmeli.");
    }
}
