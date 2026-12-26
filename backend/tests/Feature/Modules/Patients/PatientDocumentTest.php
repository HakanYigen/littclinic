<?php

namespace Tests\Feature\Modules\Patients;

use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PatientDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_upload_is_private(): void
    {
        Storage::fake('local');

        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();

        $response = $this->postJson("/api/v1/patients/{$patient->id}/documents", [
            'file' => UploadedFile::fake()->create('rapor.pdf', 100, 'application/pdf'),
        ])->assertCreated();

        $documentId = $response->json('data.id');

        $this->assertDatabaseHas('patient_documents', [
            'patient_id' => $patient->id,
            'id' => $documentId,
        ]);

        $document = $patient->documents()->first();
        Storage::disk('local')->assertExists($document->path);
    }

    public function test_document_upload_rejects_invalid_mime(): void
    {
        $this->actingAsRole('reception');

        $patient = Patient::factory()->create();

        $this->postJson("/api/v1/patients/{$patient->id}/documents", [
            'file' => UploadedFile::fake()->create('script.exe', 100),
        ])->assertUnprocessable();
    }

    public function test_document_upload_requires_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('slug', 'cashier')->firstOrFail());
        Sanctum::actingAs($user);

        $patient = Patient::factory()->create();

        $this->postJson("/api/v1/patients/{$patient->id}/documents", [
            'file' => UploadedFile::fake()->create('rapor.pdf', 100, 'application/pdf'),
        ])->assertForbidden();
    }
}
