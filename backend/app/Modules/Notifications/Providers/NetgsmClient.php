<?php

namespace App\Modules\Notifications\Providers;

use App\Modules\Notifications\Enums\SmsErrorClass;
use App\Modules\Notifications\Exceptions\NotConfiguredException;
use App\Modules\Notifications\Exceptions\SmsProviderException;
use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Netgsm REST API v3 istemcisi (https://ext-api.netgsm.com.tr).
 *
 * - Token (canlı): POST /auth/v3/token/refresh (API anahtarı = refresh_token).
 * - Token (alternatif/sandbox): POST /auth/v3/token (kullanıcı adı + şifre).
 *   Her yenileme önceki access token'ı geçersiz kılar → cache + kilit ile
 *   tek yenileme yapılır.
 * - Gönderim: POST /sms/v3/send · Rapor: GET /sms/v3/report
 */
final class NetgsmClient
{
    private const TOKEN_CACHE_KEY = 'netgsm:access_token';

    private const TOKEN_LOCK = 'netgsm:token-refresh-lock';

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function isConfigured(): bool
    {
        return $this->hasApiKey() || $this->hasCredentials();
    }

    public function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? 'https://ext-api.netgsm.com.tr'), '/');
    }

    private function hasApiKey(): bool
    {
        return filled($this->config['api_key'] ?? null);
    }

    private function hasCredentials(): bool
    {
        return filled($this->config['username'] ?? null) && filled($this->config['password'] ?? null);
    }

    private function timeout(): int
    {
        return (int) ($this->config['timeout'] ?? 15);
    }

    public function accessToken(bool $forceRefresh = false): string
    {
        if (! $this->isConfigured()) {
            throw NotConfiguredException::forProvider('Netgsm');
        }

        return Cache::lock(self::TOKEN_LOCK, 15)->block(5, function () use ($forceRefresh): string {
            if (! $forceRefresh && ($cached = Cache::get(self::TOKEN_CACHE_KEY))) {
                return $cached;
            }

            // API anahtarı varsa canlı akış (refresh_token); yoksa kullanıcı adı + şifre
            // (Netgsm sandbox demo hesabı ve eski kurulumlar için).
            if ($this->hasApiKey()) {
                $endpoint = '/auth/v3/token/refresh';
                $payload = ['refresh_token' => $this->config['api_key']];
            } else {
                $endpoint = '/auth/v3/token';
                $payload = [
                    'username' => $this->config['username'],
                    'password' => $this->config['password'],
                    'scope' => 'sms',
                ];
            }

            $response = Http::timeout($this->timeout())
                ->acceptJson()
                ->post($this->baseUrl().$endpoint, $payload);

            if ($response->failed()) {
                throw new SmsProviderException(
                    SmsErrorClass::Auth,
                    'Netgsm token alınamadı (HTTP '.$response->status().').',
                    $response->json('code'),
                    $response->json() ?? [],
                );
            }

            $token = (string) $response->json('access_token');

            if ($token === '') {
                throw new SmsProviderException(
                    SmsErrorClass::Auth,
                    'Netgsm token yanıtı geçersiz (access_token yok).',
                    $response->json('code'),
                    $response->json() ?? [],
                );
            }

            $ttl = max(60, (int) $response->json('expires_in', 3600) - 120);

            Cache::put(self::TOKEN_CACHE_KEY, $token, $ttl);

            return $token;
        });
    }

    /**
     * @return array{status: int, json: array<string, mixed>}
     */
    public function send(array $body): array
    {
        $response = $this->withToken(fn (string $token) => Http::withToken($token)
            ->timeout($this->timeout())
            ->acceptJson()
            ->post($this->baseUrl().'/sms/v3/send', $body));

        return ['status' => $response->status(), 'json' => $response->json() ?? []];
    }

    /**
     * @return array{status: int, json: array<string, mixed>}
     */
    public function report(string $jobId): array
    {
        $response = $this->withToken(fn (string $token) => Http::withToken($token)
            ->timeout($this->timeout())
            ->acceptJson()
            ->get($this->baseUrl().'/sms/v3/report', ['jobIds' => $jobId, 'page' => 0]));

        return ['status' => $response->status(), 'json' => $response->json() ?? []];
    }

    /**
     * Token süresi dolduysa (401) cache temizlenip bir kez yeniden denenir.
     */
    private function withToken(Closure $makeRequest): Response
    {
        $response = $makeRequest($this->accessToken());

        if ($response->status() === 401) {
            Cache::forget(self::TOKEN_CACHE_KEY);
            $response = $makeRequest($this->accessToken(true));
        }

        return $response;
    }
}
