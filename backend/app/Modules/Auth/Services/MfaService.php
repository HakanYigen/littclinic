<?php

namespace App\Modules\Auth\Services;

use App\Modules\Users\Models\User;
use App\Shared\Support\Totp;
use Illuminate\Support\Str;

/**
 * İki adımlı doğrulama (TOTP). Secret ve kurtarma kodları şifreli saklanır.
 * Yöneticiler için önerilir; MFA açıksa girişte kod zorunludur.
 */
class MfaService
{
    /**
     * @return array{secret: string, otpauth_url: string, recovery_codes: array<int, string>}
     */
    public function setup(User $user): array
    {
        $secret = Totp::generateSecret();

        $recoveryCodes = collect(range(1, 10))
            ->map(fn () => Str::upper(Str::random(4)).'-'.Str::upper(Str::random(4)))
            ->values()
            ->all();

        $user->forceFill([
            'mfa_secret' => $secret,
            'mfa_recovery_codes' => $recoveryCodes,
            'mfa_enabled_at' => null,
        ])->save();

        return [
            'secret' => $secret,
            'otpauth_url' => Totp::otpauthUri('LittClinic', $user->email, $secret),
            'recovery_codes' => $recoveryCodes,
        ];
    }

    public function confirm(User $user, string $code): bool
    {
        if (! $user->mfa_secret || ! Totp::verify($user->mfa_secret, $code)) {
            return false;
        }

        $user->forceFill(['mfa_enabled_at' => now()])->save();

        return true;
    }

    /**
     * Giriş doğrulaması. MFA kapalıysa true döner.
     */
    public function verify(User $user, ?string $code, ?string $recoveryCode = null): bool
    {
        if (! $user->mfa_enabled_at || ! $user->mfa_secret) {
            return true;
        }

        if ($code && Totp::verify($user->mfa_secret, $code)) {
            return true;
        }

        if ($recoveryCode) {
            $codes = $user->mfa_recovery_codes ?? [];
            $normalized = Str::upper(trim($recoveryCode));
            $index = array_search($normalized, array_map('strtoupper', $codes), true);

            if ($index !== false) {
                unset($codes[$index]);
                $user->forceFill(['mfa_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'mfa_secret' => null,
            'mfa_recovery_codes' => null,
            'mfa_enabled_at' => null,
        ])->save();
    }
}
