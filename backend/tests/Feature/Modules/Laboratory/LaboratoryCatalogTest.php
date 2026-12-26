<?php

namespace Tests\Feature\Modules\Laboratory;

use App\Modules\Laboratory\Models\LaboratoryTest;
use App\Modules\Laboratory\Models\SpecimenType;
use App\Modules\Laboratory\Models\TestCategory;
use App\Modules\Laboratory\Models\TestPanel;
use Database\Seeders\LaboratoryCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaboratoryCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_test_with_requirements_and_instructions(): void
    {
        $this->actingAsRole('business_admin');

        $specimenType = SpecimenType::query()->create(['code' => 'SERUM', 'name' => 'Serum']);

        $response = $this->postJson('/api/v1/laboratory/tests', [
            'code' => 'GLU',
            'name' => 'Açlık Kan Şekeri',
            'specimen_type_ids' => [$specimenType->id],
            'preparation_instructions' => [
                ['instruction' => '8-12 saat açlık gerekir.'],
            ],
        ])->assertCreated();

        $testId = $response->json('data.id');

        $this->assertDatabaseHas('test_specimen_requirements', [
            'laboratory_test_id' => $testId,
            'specimen_type_id' => $specimenType->id,
        ]);

        $this->assertDatabaseHas('test_preparation_instructions', [
            'laboratory_test_id' => $testId,
            'instruction' => '8-12 saat açlık gerekir.',
        ]);
    }

    public function test_new_test_is_not_usable_until_approved(): void
    {
        $this->actingAsRole('business_admin');

        $test = LaboratoryTest::query()->create(['code' => 'GLU2', 'name' => 'Şeker']);

        $this->assertFalse($test->isUsable());

        $this->postJson("/api/v1/laboratory/tests/{$test->id}/approve")->assertOk();

        $this->assertTrue($test->fresh()->isUsable());
    }

    public function test_approval_is_audited_with_approver(): void
    {
        $admin = $this->actingAsRole('business_admin');

        $test = LaboratoryTest::query()->create(['code' => 'GLU3', 'name' => 'Şeker2']);

        $this->postJson("/api/v1/laboratory/tests/{$test->id}/approve")->assertOk();

        $fresh = $test->fresh();
        $this->assertSame($admin->id, $fresh->approved_by);
        $this->assertNotNull($fresh->approved_at);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'laboratory.test.approve',
            'subject_id' => $test->id,
            'actor_id' => $admin->id,
        ]);
    }

    public function test_finance_manager_cannot_manage_lab_catalog(): void
    {
        $this->actingAsRole('finance_manager');

        $this->postJson('/api/v1/laboratory/tests', [
            'code' => 'X',
            'name' => 'Yetkisiz Tahlil',
        ])->assertForbidden();
    }

    public function test_reception_can_view_catalog_but_not_manage(): void
    {
        $this->actingAsRole('reception');

        LaboratoryTest::query()->create(['code' => 'GLU4', 'name' => 'Şeker3']);

        $this->getJson('/api/v1/laboratory/tests')->assertOk()->assertJsonCount(1, 'data');

        $this->postJson('/api/v1/laboratory/tests', [
            'code' => 'Y',
            'name' => 'Yetkisiz2',
        ])->assertForbidden();
    }

    public function test_standard_laboratory_catalog_seeder_is_idempotent(): void
    {
        $this->seed(LaboratoryCatalogSeeder::class);

        $this->assertGreaterThanOrEqual(80, LaboratoryTest::query()->where('is_approved', true)->count());
        $this->assertSame(9, TestCategory::query()->count());
        $this->assertSame(9, SpecimenType::query()->count());
        $this->assertGreaterThanOrEqual(12, TestPanel::query()->count());

        $glu = LaboratoryTest::query()->where('code', 'GLU')->firstOrFail();

        $this->assertTrue($glu->isUsable());
        $this->assertCount(1, $glu->specimenRequirements);
        $this->assertSame('SERUM', $glu->specimenRequirements->first()->specimenType->code);
        $this->assertNotEmpty($glu->preparationInstructions);

        $this->seed(LaboratoryCatalogSeeder::class);

        $this->assertSame(80, LaboratoryTest::query()->count());
        $this->assertSame(9, SpecimenType::query()->count());
        $this->assertSame(12, TestPanel::query()->count());
    }

    public function test_panel_creates_with_tests_and_requires_approval(): void
    {
        $this->actingAsRole('business_admin');

        $test = LaboratoryTest::query()->create(['code' => 'HEM', 'name' => 'Hemogram', 'is_approved' => true]);
        $panelResponse = $this->postJson('/api/v1/laboratory/test-panels', [
            'name' => 'Temel Panel',
            'code' => 'PANEL-1',
            'test_ids' => [$test->id],
        ])->assertCreated();

        $this->assertDatabaseHas('test_panel_items', [
            'test_panel_id' => $panelResponse->json('data.id'),
            'laboratory_test_id' => $test->id,
        ]);
    }
}
