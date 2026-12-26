<?php

namespace Tests\Feature\Modules\Patients;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_patients_can_be_imported_and_duplicate_phone_is_skipped(): void
    {
        $this->actingAsRole('business_admin');

        $this->postJson('/api/v1/imports/patients', [
            'rows' => [
                ['name' => 'Ayşe Yılmaz', 'phone' => '0532 123 45 67'],
                ['name' => 'Mehmet Yılmaz', 'phone' => '0532 123 45 67'],
                ['name' => 'Sare Uslu', 'phone' => ''],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.imported', 2)
            ->assertJsonPath('data.skipped', 1);

        $this->assertDatabaseHas('patients', ['first_name' => 'Ayşe', 'last_name' => 'Yılmaz']);
        $this->assertDatabaseHas('patients', ['first_name' => 'Sare']);
    }

    public function test_suppliers_can_be_imported_and_duplicate_is_skipped(): void
    {
        $this->actingAsRole('business_admin');

        $this->postJson('/api/v1/imports/suppliers', [
            'rows' => [
                ['name' => 'X Medikal', 'phone' => '0212 000 00 00'],
                ['name' => 'X Medikal', 'phone' => '0212 000 00 00'],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.skipped', 1);

        $this->assertDatabaseHas('suppliers', ['name' => 'X Medikal']);
    }

    public function test_import_requires_permission(): void
    {
        $this->actingAsRole('staff');

        $this->postJson('/api/v1/imports/patients', [
            'rows' => [['name' => 'Yetkisiz Hasta', 'phone' => '']],
        ])->assertForbidden();
    }
}
