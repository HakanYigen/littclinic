<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Services\MfaService;
use App\Modules\Users\Http\Resources\UserResource;
use App\Modules\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()->where('email', $request->string('email')->lower()->toString())->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['E-posta veya parola hatalı.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['Bu hesap pasif durumda. Yöneticinizle iletişime geçin.'],
            ]);
        }

        // İki adımlı doğrulama açıksa kod zorunlu (yöneticiler için önerilir).
        if ($user->mfa_enabled_at) {
            $otp = $request->input('otp');
            $recoveryCode = $request->input('recovery_code');

            if (! $otp && ! $recoveryCode) {
                throw ValidationException::withMessages([
                    'otp' => ['İki adımlı doğrulama kodu gerekli.'],
                ]);
            }

            if (! app(MfaService::class)->verify($user, $otp ? (string) $otp : null, $recoveryCode ? (string) $recoveryCode : null)) {
                throw ValidationException::withMessages([
                    'otp' => ['İki adımlı doğrulama kodu geçersiz.'],
                ]);
            }
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken($request->string('device_name', 'littclinic-web')->toString());

        $this->audit->record('auth.login', $user, actor: $user);

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => (new UserResource($user))->additional([
                'permissions' => $user->permissionNames(),
            ]),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            $user->currentAccessToken()?->delete();

            $this->audit->record('auth.logout', $user, actor: $user);
        }

        return response()->json(['message' => 'Çıkış yapıldı.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => new UserResource($user->load('roles')),
            'permissions' => $user->permissionNames(),
        ]);
    }

    /**
     * Tüm cihazlardaki token'ları iptal eder (cihaz/oturum yönetimi).
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->tokens()->delete();

        $this->audit->record('auth.logout_all', $user, actor: $user);

        return response()->json(['message' => 'Tüm oturumlar kapatıldı.']);
    }

    /**
     * MFA kurulumu: secret + otpauth URL + kurtarma kodları (yalnızca bir kez gösterilir).
     */
    public function mfaSetup(Request $request): JsonResponse
    {
        $data = app(MfaService::class)->setup($request->user());

        $this->audit->record('auth.mfa.setup', $request->user(), actor: $request->user());

        return response()->json(['data' => $data]);
    }

    public function mfaConfirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);

        if (! app(MfaService::class)->confirm($request->user(), $data['code'])) {
            throw ValidationException::withMessages(['code' => ['Doğrulama kodu geçersiz.']]);
        }

        $this->audit->record('auth.mfa.enabled', $request->user(), actor: $request->user());

        return response()->json(['message' => 'İki adımlı doğrulama etkinleştirildi.']);
    }

    public function mfaDisable(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => ['Parola hatalı.']]);
        }

        app(MfaService::class)->disable($request->user());

        $this->audit->record('auth.mfa.disabled', $request->user(), actor: $request->user());

        return response()->json(['message' => 'İki adımlı doğrulama kapatıldı.']);
    }
}
