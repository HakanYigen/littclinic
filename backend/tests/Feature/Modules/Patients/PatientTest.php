<?php

namespace Tests\Feature\Modules\Patients;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Finance\Models\PatientInvoice;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PatientTest extends TestCase
{
    use RefreshDatabase;

    public function test_reception_can_create_patient_with_primary_contact(): void
    {
        $this->actingAsRole('reception');

        $response = $this->postJson('/api/v1/patients', [
            'first_name' => 'Selin',
            'last_name' => 'Akdeniz',
            'birth_date' => '1990-05-12',
            'gender' => 'female',
            'phone' => '0532 123 45 67',
            'sms_consent' => true,
            'consent_source' => 'staff',
        ])->assertCreated();

        $response->assertJsonPath('data.patient_no', fn ($no) => str_starts_with($no, 'MB-'));
        $response->assertJsonPath('data.phone_primary', '+905321234567');
        $response->assertJsonPath('duplicate_warning', null);

        $this->assertDatabaseHas('patient_contacts', [
            'patient_id' => $response->json('data.id'),
            'phone' => '+905321234567',
            'relation' => 'self',
            'sms_consent' => true,
            'whatsapp_consent' => true,
            'is_primary' => 1,
        ]);
    }

    public function test_duplicate_phone_produces_warning_but_still_creates(): void
    {
        $this->actingAsRole('reception');

        $existing = Patient::factory()->create(['phone_primary' => '+905321234567']);

        $response = $this->postJson('/api/v1/patients', [
            'first_name' => 'Yeni',
            'last_name' => 'Hasta',
            'phone' => '0532-123-45-67', // farklı yazım, aynı numara
        ])->assertCreated();

        $this->assertSame($existing->id, $response->json('duplicate_warning.patient_id'));

        $this->assertDatabaseCount('patients', 2);
    }

    public function test_search_finds_patient_by_phone_or_name(): void
    {
        $this->actingAsRole('reception');

        Patient::factory()->create([
            'first_name' => 'Selin',
            'last_name' => 'Akdeniz',
            'phone_primary' => '+905321234567',
        ]);
        Patient::factory()->create(['first_name' => 'Deniz', 'last_name' => 'Yılmaz']);

        $this->getJson('/api/v1/patients?q=Selin')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/patients?q=905321234567')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/patients?q=bulunmaz')->assertJsonCount(0, 'data');
    }

    public function test_patient_list_paginates_with_scalar_meta(): void
    {
        $this->actingAsRole('reception');

        Patient::factory()->count(25)->create();

        $this->getJson('/api/v1/patients?page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 25)
            ->assertJsonPath('meta.from', 21)
            ->assertJsonPath('meta.to', 25);
    }

    public function test_user_without_permission_cannot_access_patients(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create(); // rolsüz
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/patients')->assertForbidden();
    }

    public function test_staff_cannot_create_patient(): void
    {
        $this->actingAsRole('staff');

        $this->postJson('/api/v1/patients', [
            'first_name' => 'Yetkisiz',
            'last_name' => 'Deneme',
        ])->assertForbidden();
    }

    public function test_update_renames_self_contact(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();
        $patient->contacts()->create([
            'relation' => 'self',
            'name' => 'Eski Ad',
            'phone' => '+905321234567',
            'is_primary' => true,
        ]);

        $this->patchJson("/api/v1/patients/{$patient->id}", [
            'first_name' => 'Yeni',
            'last_name' => 'İsim',
        ])->assertOk()
            ->assertJsonPath('data.contacts.0.name', 'Yeni İsim');

        $this->assertDatabaseHas('patient_contacts', [
            'patient_id' => $patient->id,
            'relation' => 'self',
            'name' => 'Yeni İsim',
        ]);
    }

    public function test_archive_sets_status_and_keeps_record(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();

        $this->postJson("/api/v1/patients/{$patient->id}/archive")->assertOk();

        $this->assertDatabaseHas('patients', [
            'id' => $patient->id,
            'status' => Patient::STATUS_ARCHIVED,
        ]);
    }

    public function test_reception_can_mark_patient_as_no_service_and_clear_it(): void
    {
        $reception = $this->actingAsRole('reception');

        $patient = Patient::factory()->create();

        $this->patchJson("/api/v1/patients/{$patient->id}/restriction", [
            'is_restricted' => true,
            'restriction_reason' => 'Geçmişte randevuya gelmedi',
        ])->assertOk()
            ->assertJsonPath('data.is_restricted', true)
            ->assertJsonPath('data.restriction_reason', 'Geçmişte randevuya gelmedi')
            ->assertJsonPath('data.restricted_by.id', $reception->id);

        $fresh = $patient->fresh();
        $this->assertTrue($fresh->is_restricted);
        $this->assertSame($reception->id, $fresh->restricted_by);
        $this->assertNotNull($fresh->restricted_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'patients.restriction.update',
            'subject_id' => $patient->id,
            'actor_id' => $reception->id,
        ]);

        $this->patchJson("/api/v1/patients/{$patient->id}/restriction", ['is_restricted' => false])
            ->assertOk()
            ->assertJsonPath('data.is_restricted', false)
            ->assertJsonPath('data.restriction_reason', null)
            ->assertJsonPath('data.restricted_at', null);

        $fresh->refresh();
        $this->assertFalse($fresh->is_restricted);
        $this->assertNull($fresh->restriction_reason);
        $this->assertNull($fresh->restricted_by);
        $this->assertNull($fresh->restricted_at);
    }

    public function test_patient_list_filters_and_exposes_no_service_flag(): void
    {
        $this->actingAsRole('business_admin');

        $restricted = Patient::factory()->restricted('Sorunlu geçmiş')->create();
        Patient::factory()->create();

        $this->getJson('/api/v1/patients?restricted=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $restricted->id)
            ->assertJsonPath('data.0.is_restricted', true)
            ->assertJsonPath('data.0.restriction_reason', 'Sorunlu geçmiş')
            ->assertJsonPath('data.0.can.delete', true);

        $this->actingAsRole('reception');

        $this->getJson("/api/v1/patients/{$restricted->id}")
            ->assertOk()
            ->assertJsonPath('data.is_restricted', true)
            ->assertJsonPath('data.can.delete', false);
    }

    public function test_admin_can_permanently_delete_patient_without_records(): void
    {
        $admin = $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $patient->contacts()->create([
            'relation' => 'self',
            'name' => $patient->full_name,
            'phone' => '+905321234567',
            'is_primary' => true,
        ]);

        $this->deleteJson("/api/v1/patients/{$patient->id}")->assertOk();

        $this->assertDatabaseMissing('patients', ['id' => $patient->id]);
        $this->assertDatabaseMissing('patient_contacts', ['patient_id' => $patient->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'patients.delete',
            'subject_id' => $patient->id,
            'actor_id' => $admin->id,
        ]);
    }

    public function test_reception_cannot_delete_patient(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();

        $this->deleteJson("/api/v1/patients/{$patient->id}")->assertForbidden();
        $this->assertDatabaseHas('patients', ['id' => $patient->id]);
    }

    public function test_patient_with_appointment_or_invoice_cannot_be_deleted(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        Appointment::query()->create([
            'patient_id' => $patient->id,
            'start_at' => now()->addDay()->setTime(10, 0),
            'end_at' => now()->addDay()->setTime(10, 30),
            'status' => 'scheduled',
            'location_type' => 'center',
        ]);

        $this->deleteJson("/api/v1/patients/{$patient->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('patient');
        $this->assertDatabaseHas('patients', ['id' => $patient->id]);

        $invoicePatient = Patient::factory()->create();
        PatientInvoice::query()->create([
            'patient_id' => $invoicePatient->id,
            'total_amount' => 500,
            'paid_amount' => 0,
            'status' => 'open',
        ]);

        $this->deleteJson("/api/v1/patients/{$invoicePatient->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('patient');
        $this->assertDatabaseHas('patients', ['id' => $invoicePatient->id]);
    }

    public function test_profile_flags_finance_permission(): void
    {
        // Finans erişimi yalnızca admin rollerindedir (D-049).
        $admin = $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();

        $this->getJson("/api/v1/patients/{$patient->id}")
            ->assertOk()
            ->assertJsonPath('data.can.view_finance', true);

        // staff rolünde finans yetkisi yok
        $this->actingAsRole('staff');

        $this->getJson("/api/v1/patients/{$patient->id}")
            ->assertOk()
            ->assertJsonPath('data.can.view_finance', false);

        // Kasiyer rolünde de artık finans erişimi yok
        $this->actingAsRole('cashier');

        $this->getJson("/api/v1/patients/{$patient->id}")
            ->assertOk()
            ->assertJsonPath('data.can.view_finance', false);

        $this->assertSame('business_admin', $admin->roles()->first()->slug);
    }
}
