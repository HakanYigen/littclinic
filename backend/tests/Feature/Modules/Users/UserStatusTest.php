<?php

namespace Tests\Feature\Modules\Users;

use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_deactivate_and_reactivate_user(): void
    {
        $this->actingAsRole('business_admin');

        $user = User::factory()->create(['is_active' => true]);
        $user->createToken('cihaz');

        $this->patchJson("/api/v1/users/{$user->id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertFalse($user->fresh()->is_active);
        // Pasif kullanıcının token'ları iptal edilir
        $this->assertSame(0, $user->tokens()->count());

        // Pasif kullanıcı giriş yapamaz
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertUnprocessable();

        $this->patchJson("/api/v1/users/{$user->id}/status", ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        // Aktifleştirilince giriş yapabilir
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token']);
    }

    public function test_user_cannot_deactivate_self(): void
    {
        $admin = $this->actingAsRole('business_admin');

        $this->patchJson("/api/v1/users/{$admin->id}/status", ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');
    }

    public function test_non_admin_cannot_change_user_status(): void
    {
        $this->actingAsRole('staff');

        $user = User::factory()->create();

        $this->patchJson("/api/v1/users/{$user->id}/status", ['is_active' => false])->assertForbidden();
    }

    public function test_status_change_is_audited(): void
    {
        $admin = $this->actingAsRole('business_admin');
        $user = User::factory()->create();

        $this->patchJson("/api/v1/users/{$user->id}/status", ['is_active' => false])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'users.deactivate',
            'subject_id' => $user->id,
            'actor_id' => $admin->id,
        ]);
    }

    public function test_admin_can_assign_roles_and_non_admin_cannot(): void
    {
        $this->actingAsRole('business_admin');
        $user = User::factory()->create();

        $this->patchJson("/api/v1/users/{$user->id}/roles", ['roles' => ['reception']])
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'reception');

        $this->assertTrue($user->fresh()->roles()->where('slug', 'reception')->exists());

        $this->actingAsRole('staff');
        $role = Role::query()->where('slug', 'reception')->firstOrFail();
        $this->patchJson("/api/v1/users/{$user->id}/roles", ['roles' => [$role->slug]])
            ->assertForbidden();
    }
}
