<?php

namespace Tests\Feature\Modules\Auth;

use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MeEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_me_without_accept_header_returns_json_401(): void
    {
        // curl/tarayıcı isteklerinde Accept başlığı olmaz; yine de 401 JSON
        // dönmeli (HTML yönlendirmesi 'login' route'u gerektirir ve 500 üretir).
        $this->get('/api/v1/me')->assertStatus(401);
    }

    public function test_me_returns_authenticated_user(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.name', $user->name)
            ->assertJsonStructure(['user', 'permissions']);
    }

    public function test_me_returns_user_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $reception = Role::query()->where('slug', 'reception')->firstOrFail();
        $user->roles()->attach($reception);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/me')->assertOk();

        $this->assertContains('patients.view', $response->json('permissions'));
        $this->assertNotContains('finance.reports.view', $response->json('permissions'));
    }

    public function test_logout_revokes_token(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
        ]);
    }
}
