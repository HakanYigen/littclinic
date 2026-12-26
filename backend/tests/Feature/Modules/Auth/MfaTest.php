<?php

namespace Tests\Feature\Modules\Auth;

use App\Modules\Users\Models\User;
use App\Shared\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MfaTest extends TestCase
{
    use RefreshDatabase;

    public function test_mfa_setup_confirm_and_login_flow(): void
    {
        $user = $this->actingAsRole('business_admin');

        $setup = $this->postJson('/api/v1/auth/mfa/setup')
            ->assertOk()
            ->json('data');

        $this->assertNotEmpty($setup['secret']);
        $this->assertCount(10, $setup['recovery_codes']);
        $this->assertStringStartsWith('otpauth://totp/', $setup['otpauth_url']);

        // Yanlış kod reddedilir
        $this->postJson('/api/v1/auth/mfa/confirm', ['code' => '000000'])->assertUnprocessable();

        $this->postJson('/api/v1/auth/mfa/confirm', ['code' => Totp::code($setup['secret'])])->assertOk();

        $this->assertNotNull($user->fresh()->mfa_enabled_at);

        // Çıkış + giriş: kod zorunlu
        $this->postJson('/api/v1/auth/logout')->assertOk();

        $payload = ['email' => $user->email, 'password' => 'password'];

        $this->postJson('/api/v1/auth/login', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('otp');

        $this->postJson('/api/v1/auth/login', $payload + ['otp' => '000000'])
            ->assertUnprocessable();

        $this->postJson('/api/v1/auth/login', $payload + ['otp' => Totp::code($setup['secret'])])
            ->assertOk()
            ->assertJsonStructure(['token']);
    }

    public function test_recovery_code_can_be_used_once(): void
    {
        $user = $this->actingAsRole('business_admin');

        $setup = $this->postJson('/api/v1/auth/mfa/setup')->json('data');
        $this->postJson('/api/v1/auth/mfa/confirm', ['code' => Totp::code($setup['secret'])])->assertOk();

        $this->postJson('/api/v1/auth/logout')->assertOk();

        $recoveryCode = $setup['recovery_codes'][0];

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
            'recovery_code' => $recoveryCode,
        ])->assertOk();

        // Aynı kurtarma kodu ikinci kez çalışmaz
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
            'recovery_code' => $recoveryCode,
        ])->assertUnprocessable();
    }

    public function test_mfa_disable_requires_password(): void
    {
        $user = $this->actingAsRole('business_admin');

        $setup = $this->postJson('/api/v1/auth/mfa/setup')->json('data');
        $this->postJson('/api/v1/auth/mfa/confirm', ['code' => Totp::code($setup['secret'])])->assertOk();

        $this->postJson('/api/v1/auth/mfa/disable', ['password' => 'yanlis'])->assertUnprocessable();

        $this->postJson('/api/v1/auth/mfa/disable', ['password' => 'password'])->assertOk();

        $this->assertNull($user->fresh()->mfa_enabled_at);
    }

    public function test_logout_all_revokes_all_tokens(): void
    {
        $user = $this->actingAsRole('business_admin');
        $user->createToken('ikinci-cihaz');

        $this->postJson('/api/v1/auth/logout-all')->assertOk();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_secrets_are_never_exposed_in_user_payload(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['mfa_secret' => Totp::generateSecret()])->save();

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/me')->assertOk();

        $this->assertArrayNotHasKey('mfa_secret', $response->json('user'));
        $this->assertStringNotContainsString($user->mfa_secret, $response->getContent());
    }
}
