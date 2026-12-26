<?php

namespace App\Modules\Notifications\Contracts;

/**
 * WhatsApp Business Platform arayüzü. Hesap/şablon bilgileri verilmeden
 * canlı gönderim yapılmaz; isConfigured() false döner.
 */
interface WhatsAppProviderInterface
{
    public function code(): string;

    public function isConfigured(): bool;

    /**
     * @return array<string, mixed>
     */
    public function sendTemplate(string $to, string $templateName, array $parameters): array;
}
