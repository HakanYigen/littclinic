<?php

namespace App\Modules\Notifications\Providers;

use App\Modules\Notifications\Contracts\WhatsAppProviderInterface;
use App\Modules\Notifications\Exceptions\NotConfiguredException;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Business Platform adaptörü (iskelet).
 *
 * Hesap, telefon numarası ve onaylı şablon bilgileri verilmeden canlı
 * gönderim YAPILMAZ; isConfigured() false döner ve çağrı açık hata verir.
 * Gerçek API sözleşmesi credentials geldiğinde doğrulanacak.
 */
final class WhatsAppBusinessProvider implements WhatsAppProviderInterface
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function code(): string
    {
        return 'whatsapp';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['base_url'] ?? null)
            && filled($this->config['token'] ?? null)
            && filled($this->config['phone_id'] ?? null);
    }

    public function sendTemplate(string $to, string $templateName, array $parameters): array
    {
        if (! $this->isConfigured()) {
            throw NotConfiguredException::forProvider('WhatsApp');
        }

        $response = Http::withToken((string) $this->config['token'])
            ->timeout(15)
            ->acceptJson()
            ->post(rtrim((string) $this->config['base_url'], '/').'/'.$this->config['phone_id'].'/messages', [
                'messaging_product' => 'whatsapp',
                'to' => $to,
                'type' => 'template',
                'template' => [
                    'name' => $templateName,
                    'language' => ['code' => 'tr'],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => array_map(fn ($value) => ['type' => 'text', 'text' => (string) $value], $parameters),
                    ]],
                ],
            ]);

        if ($response->failed()) {
            throw new \RuntimeException('WhatsApp gönderimi başarısız (HTTP '.$response->status().').');
        }

        return $response->json() ?? [];
    }
}
