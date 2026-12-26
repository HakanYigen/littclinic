<?php

namespace Tests\Feature\Modules\Reports;

use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Personel profilinden panel giriş şifresi belirleme/değiştirme:
 * yetki, doğrulama, eski oturumların kapatılması ve süper admin koruması.
 */
class StaffPasswordTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Employee}
     */
    private function staffEmployee(): array
    {
        $user = User::factory()->create([
            'name' => 'Selin Demir',
            'email' => 'selin@example.test',
            'password' => 'EskiSifre123',
        ]);

        $employee = Employee::factory()->create(['user_id' => $user->id]);

        return [$user, $employee];
    }

    public function test_super_admin_can_set_staff_password_and_user_can_login_with_it(): void
    {
        $this->actingAsRole('super_admin');
        [$user, $employee] = $this->staffEmployee();
        $user->createToken('eski-cihaz');

        $this->patchJson("/api/v1/reports/staff/{$employee->id}/profile", [
            'email' => 'selin.yeni@example.test',
            'password' => 'YeniSifre2026',
            'password_confirmation' => 'YeniSifre2026',
        ])->assertOk()
            ->assertJsonPath('data.id', $employee->id)
            ->assertJsonPath('data.password_changed', true);

        $user->refresh();
        $this->assertSame('selin.yeni@example.test', $user->email);
        $this->assertTrue(Hash::check('YeniSifre2026', $user->password));
        $this->assertFalse(Hash::check('EskiSifre123', $user->password));

        // Şifre değişince eski oturum token'ları iptal edilir
        $this->assertSame(0, $user->tokens()->count());

        // Audit kaydında şifre değeri bulunmaz
        $audit = DB::table('audit_logs')
            ->where('action', 'reports.staff.profile_update')
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('"password_changed":true', (string) $audit->metadata);
        $this->assertStringNotContainsString('YeniSifre2026', (string) $audit->metadata);

        // Eski şifreyle giriş başarısız, yeni şifreyle başarılı
        $this->postJson('/api/v1/auth/login', [
            'email' => 'selin.yeni@example.test',
            'password' => 'EskiSifre123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson('/api/v1/auth/login', [
            'email' => 'selin.yeni@example.test',
            'password' => 'YeniSifre2026',
            'device_name' => 'test-cihaz',
        ])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_blank_password_keeps_existing_password_and_sessions(): void
    {
        $this->actingAsRole('super_admin');
        [$user, $employee] = $this->staffEmployee();
        $user->createToken('mobil');

        $this->patchJson("/api/v1/reports/staff/{$employee->id}/profile", [
            'name' => 'Selin Demir Güncel',
            'password' => '',
            'password_confirmation' => '',
        ])->assertOk()
            ->assertJsonPath('data.password_changed', false);

        $user->refresh();
        $this->assertSame('Selin Demir Güncel', $user->name);
        $this->assertTrue(Hash::check('EskiSifre123', $user->password));
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_password_validation_requires_minimum_length_and_confirmation(): void
    {
        $this->actingAsRole('super_admin');
        [$user, $employee] = $this->staffEmployee();

        // Kısa şifre
        $this->patchJson("/api/v1/reports/staff/{$employee->id}/profile", [
            'password' => 'kisa',
            'password_confirmation' => 'kisa',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password')
            ->assertJsonPath('errors.password.0', 'Şifre en az 8 karakter olmalıdır.');

        // Tekrar eşleşmiyor
        $this->patchJson("/api/v1/reports/staff/{$employee->id}/profile", [
            'password' => 'UzunSifre123',
            'password_confirmation' => 'BaskaSifre123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password')
            ->assertJsonPath('errors.password.0', 'Şifre ve şifre tekrarı eşleşmiyor.');

        // Tekrar alanı hiç gönderilmedi
        $this->patchJson("/api/v1/reports/staff/{$employee->id}/profile", [
            'password' => 'UzunSifre123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check('EskiSifre123', $user->fresh()->password));
    }

    public function test_business_admin_cannot_change_super_admin_password_but_can_change_staff_password(): void
    {
        $this->actingAsRole('business_admin');

        $superAdmin = User::factory()->create(['password' => 'EskiSifre123']);
        $superAdmin->roles()->attach(Role::query()->where('slug', 'super_admin')->firstOrFail());
        $superEmployee = Employee::factory()->create(['user_id' => $superAdmin->id]);

        $this->patchJson("/api/v1/reports/staff/{$superEmployee->id}/profile", [
            'password' => 'YeniSifre2026',
            'password_confirmation' => 'YeniSifre2026',
        ])->assertForbidden();
        $this->assertTrue(Hash::check('EskiSifre123', $superAdmin->fresh()->password));

        $this->getJson("/api/v1/reports/staff/{$superEmployee->id}")
            ->assertOk()
            ->assertJsonPath('data.profile.has_account', true)
            ->assertJsonPath('data.profile.can_change_password', false);

        // Normal personelin şifresini işletme yöneticisi belirleyebilir
        [$staffUser, $staffEmployee] = $this->staffEmployee();

        $this->getJson("/api/v1/reports/staff/{$staffEmployee->id}")
            ->assertOk()
            ->assertJsonPath('data.profile.can_change_password', true);

        $this->patchJson("/api/v1/reports/staff/{$staffEmployee->id}/profile", [
            'password' => 'YeniSifre2026',
            'password_confirmation' => 'YeniSifre2026',
        ])->assertOk()->assertJsonPath('data.password_changed', true);

        $this->assertTrue(Hash::check('YeniSifre2026', $staffUser->fresh()->password));

        // Süper admin ise süper admin hesabının şifresini değiştirebilir
        $this->actingAsRole('super_admin');
        $this->getJson("/api/v1/reports/staff/{$superEmployee->id}")
            ->assertOk()
            ->assertJsonPath('data.profile.can_change_password', true);
        $this->patchJson("/api/v1/reports/staff/{$superEmployee->id}/profile", [
            'password' => 'SuperYeni2026',
            'password_confirmation' => 'SuperYeni2026',
        ])->assertOk()->assertJsonPath('data.password_changed', true);
        $this->assertTrue(Hash::check('SuperYeni2026', $superAdmin->fresh()->password));
    }

    public function test_password_cannot_be_set_when_employee_has_no_linked_user(): void
    {
        $this->actingAsRole('super_admin');
        $employee = Employee::factory()->create(['user_id' => null]);

        $this->patchJson("/api/v1/reports/staff/{$employee->id}/profile", [
            'password' => 'YeniSifre2026',
            'password_confirmation' => 'YeniSifre2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->getJson("/api/v1/reports/staff/{$employee->id}")
            ->assertOk()
            ->assertJsonPath('data.profile.has_account', false)
            ->assertJsonPath('data.profile.can_change_password', false);
    }

    public function test_changing_own_password_keeps_current_token_and_revokes_other_sessions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['password' => 'EskiSifre123']);
        $admin->roles()->attach(Role::query()->where('slug', 'super_admin')->firstOrFail());
        $employee = Employee::factory()->create(['user_id' => $admin->id]);

        $otherDevice = $admin->createToken('diger-cihaz');
        $currentDevice = $admin->createToken('bu-cihaz');

        $this->withToken($currentDevice->plainTextToken)
            ->patchJson("/api/v1/reports/staff/{$employee->id}/profile", [
                'password' => 'YeniSifre2026',
                'password_confirmation' => 'YeniSifre2026',
            ])->assertOk()
            ->assertJsonPath('data.password_changed', true);

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $currentDevice->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherDevice->accessToken->id]);
        $this->assertTrue(Hash::check('YeniSifre2026', $admin->fresh()->password));
    }
}
