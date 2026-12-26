<?php

namespace Tests\Feature\Modules\Notifications;

use App\Modules\Notifications\Dtos\SmsMessage;
use App\Modules\Notifications\Enums\SmsErrorClass;
use App\Modules\Notifications\Exceptions\NotConfiguredException;
use App\Modules\Notifications\Exceptions\SmsProviderException;
use App\Modules\Notifications\Providers\NetgsmClient;
use App\Modules\Notifications\Providers\NetgsmSmsProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Netgsm SMS API v3 adaptörünün HTTP sözleşme testleri (Http::fake ile).
 * Resmi doküman: POST /auth/v3/token/refresh (API anahtarı),
 * POST /auth/v3/token (kullanıcı adı/şifre, sandbox), POST /sms/v3/send,
 * GET /sms/v3/report. Canlı SMS gönderilmez.
 */
class NetgsmProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function provider(array $overrides = []): NetgsmSmsProvider
    {
        $config = array_merge([
            'base_url' => 'https://ext-api.netgsm.com.tr',
            'api_key' => 'test-api-key',
            'username' => null,
            'password' => null,
            'sender' => 'LITTCLINIC',
            'sandbox' => false,
            'timeout' => 5,
        ], $overrides);

        return new NetgsmSmsProvider(new NetgsmClient($config), $config['sender']);
    }

    private function message(): SmsMessage
    {
        return new SmsMessage('+905321234567', 'Merhaba', 'littclinic-job-12');
    }

    public function test_api_key_auth_token_is_cached_and_send_request_matches_contract(): void
    {
        Http::fake([
            'https://ext-api.netgsm.com.tr/auth/v3/token/refresh' => Http::response([
                'access_token' => 'tok-1',
                'token_type' => 'Bearer',
                'expires_in' => 86400,
            ], 200),
            'https://ext-api.netgsm.com.tr/sms/v3/send' => Http::response([
                'jobId' => '179309912974612345062827',
                'status' => 'QUEUED',
                'accepted' => 1,
                'rejected' => 0,
                'rejectedItems' => [],
                'rejectedItemsTruncated' => false,
                'referenceId' => 'littclinic-job-12',
            ], 202),
        ]);

        $provider = $this->provider();
        $this->assertTrue($provider->isConfigured());

        $result = $provider->send($this->message());

        $this->assertTrue($result->accepted);
        $this->assertSame('179309912974612345062827', $result->providerMessageId);
        $this->assertSame('QUEUED', $result->providerStatus);

        // İkinci gönderim token'ı cache'ten kullanmalı (tekrar token istenmez)
        $provider->send($this->message());

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://ext-api.netgsm.com.tr/auth/v3/token/refresh'
            && $request['refresh_token'] === 'test-api-key');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://ext-api.netgsm.com.tr/sms/v3/send'
            && $request->hasHeader('Authorization', 'Bearer tok-1')
            && $request['sender'] === 'LITTCLINIC'
            && $request['encoding'] === 'TURKISH'
            && $request['referenceId'] === 'littclinic-job-12'
            && $request['messages'] === [['text' => 'Merhaba', 'recipient' => '+905321234567']]);

        Http::assertSentCount(3); // 1 token + 2 gönderim
    }

    public function test_username_password_auth_uses_token_endpoint_for_sandbox(): void
    {
        Http::fake([
            'https://ext-sandbox.netgsm.com.tr/auth/v3/token' => Http::response([
                'access_token' => 'sandbox-token',
                'token_type' => 'Bearer',
                'expires_in' => 86400,
            ], 200),
            'https://ext-sandbox.netgsm.com.tr/sms/v3/send' => Http::response([
                'jobId' => 'sandbox-job-1',
                'status' => 'QUEUED',
                'accepted' => 1,
                'rejected' => 0,
                'rejectedItems' => [],
            ], 202),
        ]);

        $provider = $this->provider([
            'base_url' => 'https://ext-sandbox.netgsm.com.tr',
            'api_key' => null,
            'username' => '8500000000',
            'password' => 'password001',
            'sender' => 'TESTHEADER',
            'sandbox' => true,
        ]);

        $result = $provider->send($this->message());

        $this->assertTrue($result->accepted);
        $this->assertSame('sandbox-job-1', $result->providerMessageId);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://ext-sandbox.netgsm.com.tr/auth/v3/token'
            && $request['username'] === '8500000000'
            && $request['password'] === 'password001'
            && $request['scope'] === 'sms');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://ext-sandbox.netgsm.com.tr/sms/v3/send'
            && $request->hasHeader('Authorization', 'Bearer sandbox-token')
            && $request['sender'] === 'TESTHEADER');
    }

    public function test_401_on_send_refreshes_token_once_and_retries(): void
    {
        Http::fake([
            'https://ext-api.netgsm.com.tr/auth/v3/token/refresh' => Http::sequence()
                ->push(['access_token' => 'tok-old', 'expires_in' => 3600], 200)
                ->push(['access_token' => 'tok-new', 'expires_in' => 3600], 200),
            'https://ext-api.netgsm.com.tr/sms/v3/send' => Http::sequence()
                ->push(['code' => 'UNAUTHENTICATED', 'message' => 'invalid or expired token'], 401)
                ->push(['jobId' => 'J-NEW', 'status' => 'QUEUED', 'accepted' => 1, 'rejectedItems' => []], 202),
        ]);

        $result = $this->provider()->send($this->message());

        $this->assertTrue($result->accepted);
        $this->assertSame('J-NEW', $result->providerMessageId);

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer tok-old'));
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer tok-new'));
        Http::assertSentCount(4); // token + send(401) + token yenileme + send(202)
    }

    public function test_send_error_responses_are_classified(): void
    {
        $cases = [
            '422 REJECTED_HEADER' => [422, ['code' => 'REJECTED_HEADER'], SmsErrorClass::InvalidSender, 'REJECTED_HEADER'],
            '422 NO_DELIVERABLE_MESSAGES' => [422, ['code' => 'NO_DELIVERABLE_MESSAGES', 'rejectedItems' => [['reason' => 'MESSAGE_TOO_LONG']]], SmsErrorClass::InvalidNumber, 'NO_DELIVERABLE_MESSAGES'],
            '429 rate limit' => [429, ['code' => 'RATE_LIMITED'], SmsErrorClass::Limit, 'RATE_LIMITED'],
            '503 service unavailable' => [503, ['code' => 'SERVICE_UNAVAILABLE'], SmsErrorClass::Transient, 'SERVICE_UNAVAILABLE'],
            '500 internal error' => [500, ['code' => 'INTERNAL_ERROR'], SmsErrorClass::Transient, 'INTERNAL_ERROR'],
            '403 forbidden' => [403, ['code' => 'FORBIDDEN'], SmsErrorClass::Auth, 'FORBIDDEN'],
            '400 invalid request' => [400, ['code' => 'INVALID_REQUEST'], SmsErrorClass::Unknown, 'INVALID_REQUEST'],
            '202 accepted 0 invalid recipient' => [202, ['jobId' => 'J', 'status' => 'QUEUED', 'accepted' => 0, 'rejected' => 1, 'rejectedItems' => [['reason' => 'INVALID_RECIPIENT']]], SmsErrorClass::InvalidNumber, 'INVALID_RECIPIENT'],
        ];

        $sendSequence = Http::sequence();
        foreach ($cases as [$status, $body]) {
            $sendSequence->push($body, $status);
        }

        Http::fake([
            'https://ext-api.netgsm.com.tr/auth/v3/token/refresh' => Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
            'https://ext-api.netgsm.com.tr/sms/v3/send' => $sendSequence,
        ]);

        $provider = $this->provider();

        foreach ($cases as $label => [$status, $body, $expectedClass, $expectedCode]) {
            $result = $provider->send($this->message());

            $this->assertFalse($result->accepted, $label);
            $this->assertSame($expectedClass, $result->errorClass, $label);
            $this->assertSame($expectedCode, $result->errorCode, $label);
        }
    }

    public function test_invalid_api_key_token_raises_auth_exception(): void
    {
        Http::fake([
            'https://ext-api.netgsm.com.tr/auth/v3/token/refresh' => Http::response([
                'code' => 'invalid_refresh_token',
                'message' => 'invalid refresh token',
            ], 401),
        ]);

        try {
            $this->provider()->send($this->message());
            $this->fail('SmsProviderException bekleniyordu.');
        } catch (SmsProviderException $exception) {
            $this->assertSame(SmsErrorClass::Auth, $exception->errorClass);
            $this->assertStringContainsString('HTTP 401', $exception->getMessage());
            $this->assertSame('invalid_refresh_token', $exception->errorCode);
            $this->assertFalse($exception->errorClass->isRetryable());
        }
    }

    public function test_token_response_without_access_token_raises_auth_exception(): void
    {
        Http::fake([
            'https://ext-api.netgsm.com.tr/auth/v3/token/refresh' => Http::response([
                'token_type' => 'Bearer',
            ], 200),
        ]);

        try {
            $this->provider()->send($this->message());
            $this->fail('SmsProviderException bekleniyordu.');
        } catch (SmsProviderException $exception) {
            $this->assertSame(SmsErrorClass::Auth, $exception->errorClass);
            $this->assertStringContainsString('access_token', $exception->getMessage());
        }
    }

    public function test_report_maps_delivered_not_delivered_and_pending(): void
    {
        Http::fake([
            'https://ext-api.netgsm.com.tr/auth/v3/token/refresh' => Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
            'https://ext-api.netgsm.com.tr/sms/v3/report*' => Http::sequence()
                ->push(['count' => 1, 'page' => 0, 'reports' => [[
                    'jobId' => 'J1', 'status' => 'DELIVERED', 'deliveredAt' => '2026-08-31T12:34:56+03:00', 'failReason' => null,
                ]]], 200)
                ->push(['count' => 1, 'page' => 0, 'reports' => [[
                    'jobId' => 'J2', 'status' => 'NOT_DELIVERED', 'deliveredAt' => null, 'failReason' => 'TIMEOUT',
                ]]], 200)
                ->push(['count' => 0, 'page' => 0, 'reports' => []], 200)
                ->push(['count' => 1, 'page' => 0, 'reports' => [[
                    'jobId' => 'J4', 'status' => 'PENDING', 'deliveredAt' => null, 'failReason' => null,
                ]]], 200),
        ]);

        $provider = $this->provider();

        $delivered = $provider->deliveryStatus('J1');
        $this->assertSame('delivered', $delivered->status);
        $this->assertSame('2026-08-31T12:34:56+03:00', $delivered->deliveredAt);
        $this->assertNull($delivered->failReason);

        $notDelivered = $provider->deliveryStatus('J2');
        $this->assertSame('not_delivered', $notDelivered->status);
        $this->assertSame('TIMEOUT', $notDelivered->failReason);

        $this->assertSame('pending', $provider->deliveryStatus('J3')->status);
        $this->assertSame('pending', $provider->deliveryStatus('J4')->status);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://ext-api.netgsm.com.tr/sms/v3/report')
            && ($request->data()['jobIds'] ?? null) === 'J1'
            && ($request->data()['page'] ?? null) === 0
            && $request->hasHeader('Authorization', 'Bearer tok'));
    }

    public function test_not_configured_without_api_key_or_credentials(): void
    {
        $noKey = $this->provider(['api_key' => null, 'username' => null, 'password' => null]);
        $this->assertFalse($noKey->isConfigured());

        try {
            $noKey->send($this->message());
            $this->fail('NotConfiguredException bekleniyordu.');
        } catch (NotConfiguredException) {
            $this->addToAssertionCount(1);
        }

        // API anahtarı var ama gönderici başlığı yok → yapılandırılmamış sayılır
        $noSender = $this->provider(['sender' => null]);
        $this->assertFalse($noSender->isConfigured());

        // Kullanıcı adı var, şifre yok → yapılandırılmamış sayılır
        $halfCredentials = $this->provider(['api_key' => null, 'username' => '8500000000', 'password' => null]);
        $this->assertFalse($halfCredentials->isConfigured());
    }
}
