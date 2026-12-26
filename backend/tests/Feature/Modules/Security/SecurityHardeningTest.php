<?php

namespace Tests\Feature\Modules\Security;

use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_of_another_patient_cannot_be_updated_through_patient_route(): void
    {
        $this->actingAsRole('reception');

        $patientA = Patient::factory()->create();
        $patientB = Patient::factory()->create();

        $contactB = $patientB->contacts()->create([
            'relation' => 'self',
            'name' => 'B Hastası',
            'phone' => '+905321112233',
            'is_active' => true,
            'is_primary' => true,
        ]);

        $this->patchJson("/api/v1/patients/{$patientA->id}/contacts/{$contactB->id}", [
            'name' => 'Ele Geçirildi',
            'phone' => '+905329998877',
        ])->assertNotFound();

        $this->assertDatabaseHas('patient_contacts', [
            'id' => $contactB->id,
            'name' => 'B Hastası',
            'phone' => '+905321112233',
        ]);
    }

    public function test_business_admin_cannot_assign_or_remove_super_admin(): void
    {
        $this->actingAsRole('business_admin');

        $target = User::factory()->create();

        $this->patchJson("/api/v1/users/{$target->id}/roles", ['roles' => ['super_admin']])
            ->assertForbidden();

        $super = User::factory()->create();
        $super->roles()->attach(Role::query()->where('slug', 'super_admin')->firstOrFail());

        $this->patchJson("/api/v1/users/{$super->id}/roles", ['roles' => ['reception']])
            ->assertForbidden();
    }

    public function test_business_admin_cannot_deactivate_super_admin(): void
    {
        $this->actingAsRole('business_admin');

        $super = User::factory()->create();
        $super->roles()->attach(Role::query()->where('slug', 'super_admin')->firstOrFail());

        $this->patchJson("/api/v1/users/{$super->id}/status", ['is_active' => false])
            ->assertForbidden();

        $this->assertTrue($super->fresh()->is_active);
    }

    public function test_security_headers_are_present(): void
    {
        $api = $this->getJson('/api/v1/site/branding')->assertOk();
        $api->assertHeader('X-Content-Type-Options', 'nosniff');
        $api->assertHeader('X-Frame-Options', 'DENY');
        $api->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("default-src 'none'", (string) $api->headers->get('Content-Security-Policy'));

        $spa = $this->get('/');
        $spa->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("script-src 'self'", (string) $spa->headers->get('Content-Security-Policy'));
    }
}
