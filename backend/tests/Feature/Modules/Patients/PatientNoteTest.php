<?php

namespace Tests\Feature\Modules\Patients;

use App\Modules\Patients\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_reception_can_add_normal_note(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();

        $this->postJson("/api/v1/patients/{$patient->id}/notes", [
            'content' => 'Hasta pazartesi aradı, ilaç bilgisi istedi.',
        ])->assertCreated();

        $this->assertDatabaseHas('patient_notes', [
            'patient_id' => $patient->id,
            'is_sensitive' => false,
        ]);
    }

    public function test_sensitive_note_requires_notes_permission(): void
    {
        $this->actingAsRole('reception'); // reception'da patients.notes.manage YOK

        $patient = Patient::factory()->create();

        $this->postJson("/api/v1/patients/{$patient->id}/notes", [
            'content' => 'Hassas sağlık bilgisi.',
            'is_sensitive' => true,
        ])->assertForbidden();
    }

    public function test_business_admin_can_add_sensitive_note(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();

        $this->postJson("/api/v1/patients/{$patient->id}/notes", [
            'content' => 'Hassas sağlık bilgisi.',
            'is_sensitive' => true,
        ])->assertCreated();
    }

    public function test_sensitive_notes_are_hidden_without_permission(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();
        $patient->notes()->create(['author_id' => null, 'content' => 'Normal not', 'is_sensitive' => false]);
        $patient->notes()->create(['author_id' => null, 'content' => 'Hassas not', 'is_sensitive' => true]);

        $this->getJson("/api/v1/patients/{$patient->id}/notes")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.content', 'Normal not');
    }
}
