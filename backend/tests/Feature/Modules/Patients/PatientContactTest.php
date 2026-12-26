<?php

namespace Tests\Feature\Modules\Patients;

use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientContact;
use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PatientContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_patient_can_have_multiple_contacts(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();

        foreach ([
            ['relation' => 'self', 'name' => 'Ayşe Yılmaz', 'phone' => '0532 111 11 11'],
            ['relation' => 'spouse', 'name' => 'Mehmet Yılmaz', 'phone' => '0533 222 22 22'],
            ['relation' => 'child', 'name' => 'Elif Yılmaz', 'phone' => '0534 333 33 33'],
        ] as $contact) {
            $this->postJson("/api/v1/patients/{$patient->id}/contacts", $contact)->assertCreated();
        }

        // Kabul testi 10: bir hastaya üç farklı numara eklenebilmeli
        $this->assertSame(3, $patient->contacts()->count());
    }

    public function test_phone_is_normalized_on_contact_create(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();

        $this->postJson("/api/v1/patients/{$patient->id}/contacts", [
            'relation' => 'spouse',
            'name' => 'Eş',
            'phone' => '0533-444-55-66',
        ])->assertCreated();

        $this->assertDatabaseHas('patient_contacts', [
            'patient_id' => $patient->id,
            'phone' => '+905334445566',
        ]);
    }

    public function test_only_one_primary_contact_exists_after_switch(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();
        $primary = PatientContact::factory()->for($patient)->create(['phone' => '+905321111111', 'is_primary' => true]);
        $secondary = PatientContact::factory()->for($patient)->notPrimary()->create(['phone' => '+905322222222']);

        $this->postJson("/api/v1/patients/{$patient->id}/contacts/{$secondary->id}/make-primary")->assertOk();

        $this->assertSame(1, $patient->contacts()->whereNotNull('is_primary')->count());
        $this->assertSame($secondary->id, $patient->contacts()->whereNotNull('is_primary')->value('id'));
        $this->assertFalse($primary->fresh()->is_primary);

        // Hasta birincil numarası da senkronlanır
        $this->assertSame('+905322222222', $patient->fresh()->phone_primary);
    }

    public function test_primary_contact_cannot_be_deactivated(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();
        $primary = PatientContact::factory()->for($patient)->create(['is_primary' => true]);

        $this->postJson("/api/v1/patients/{$patient->id}/contacts/{$primary->id}/deactivate")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact');

        $this->assertTrue($primary->fresh()->is_active);
    }

    public function test_non_primary_contact_can_be_deactivated(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();
        $contact = PatientContact::factory()->for($patient)->notPrimary()->create();

        $this->postJson("/api/v1/patients/{$patient->id}/contacts/{$contact->id}/deactivate")->assertOk();

        $this->assertFalse($contact->fresh()->is_active);
    }

    public function test_consent_changes_are_tracked_with_timestamp(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();
        $contact = PatientContact::factory()->for($patient)->notPrimary()->withoutSmsConsent()->create();

        $this->patchJson("/api/v1/patients/{$patient->id}/contacts/{$contact->id}", [
            'sms_consent' => true,
            'consent_source' => 'staff',
        ])->assertOk();

        $fresh = $contact->fresh();
        $this->assertTrue($fresh->sms_consent);
        $this->assertNotNull($fresh->consent_at);
        $this->assertSame('staff', $fresh->consent_source);
    }

    public function test_contact_requires_manage_contacts_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('slug', 'staff')->firstOrFail());
        Sanctum::actingAs($user);

        $patient = Patient::factory()->create();

        $this->postJson("/api/v1/patients/{$patient->id}/contacts", [
            'relation' => 'other',
            'name' => 'Kişi',
            'phone' => '0532 999 99 99',
        ])->assertForbidden();
    }

    public function test_new_contacts_default_to_consent_enabled(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();

        $this->postJson("/api/v1/patients/{$patient->id}/contacts", [
            'relation' => 'spouse',
            'name' => 'Eş',
            'phone' => '0533 444 55 66',
        ])->assertCreated()
            ->assertJsonPath('data.sms_consent', true)
            ->assertJsonPath('data.whatsapp_consent', true);
    }
}
