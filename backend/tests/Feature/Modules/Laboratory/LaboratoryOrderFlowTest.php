<?php

namespace Tests\Feature\Modules\Laboratory;

use App\Modules\Laboratory\Models\LaboratoryTest;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabSpecimen;
use App\Modules\Laboratory\Models\SpecimenBarcode;
use App\Modules\Laboratory\Models\SpecimenType;
use App\Modules\Laboratory\Models\TestPanel;
use App\Modules\Patients\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * FAZ 4 kabul testleri: tahlil seçimi, tahlil-numune eşleşmesi, çoklu
 * numune/tahlil, benzersiz barkod, yeniden baskı, idempotency, statü akışı,
 * kan alma kaydı, yetki.
 */
class LaboratoryOrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private SpecimenType $serum;

    private SpecimenType $urine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->serum = SpecimenType::query()->create(['code' => 'SERUM', 'name' => 'Serum']);
        $this->urine = SpecimenType::query()->create(['code' => 'URINE', 'name' => 'İdrar']);
    }

    /**
     * @param  array<int, SpecimenType>  $types
     */
    private function makeTest(string $code, string $name, array $types = [], bool $approved = true): LaboratoryTest
    {
        $test = LaboratoryTest::query()->create([
            'code' => $code,
            'name' => $name,
            'is_active' => true,
            'is_approved' => $approved,
            'approved_at' => $approved ? now() : null,
        ]);

        foreach ($types as $type) {
            $test->specimenRequirements()->create(['specimen_type_id' => $type->id, 'is_required' => true]);
        }

        return $test;
    }

    private function createOrder(array $testIds, array $panelIds = []): LabOrder
    {
        $this->actingAsRole('reception');

        $response = $this->postJson('/api/v1/laboratory/orders', [
            'patient_id' => Patient::factory()->create()->id,
            'test_ids' => $testIds,
            'panel_ids' => $panelIds,
        ])->assertCreated();

        return LabOrder::query()->findOrFail($response->json('data.id'));
    }

    private function createSpecimen(LabOrder $order, SpecimenType $type, array $itemIds, ?string $idempotencyKey = null): array
    {
        $request = $this->actingAsRole('phlebotomist');

        $headers = $idempotencyKey ? ['Idempotency-Key' => $idempotencyKey] : [];

        return $this->withHeaders($headers)
            ->postJson("/api/v1/laboratory/orders/{$order->id}/specimens", [
                'specimen_type_id' => $type->id,
                'lab_order_item_ids' => $itemIds,
            ])
            ->assertCreated()
            ->json('data');
    }

    public function test_order_creation_expands_panel_and_creates_items(): void
    {
        $testA = $this->makeTest('GLU', 'Glukoz', [$this->serum]);
        $testB = $this->makeTest('HEM', 'Hemogram', [$this->serum]);

        $panel = TestPanel::query()->create(['name' => 'Temel Panel', 'code' => 'PANEL-1', 'is_active' => true, 'is_approved' => true]);
        $panel->tests()->sync([$testA->id, $testB->id]);

        $order = $this->createOrder([], [$panel->id]);

        $this->assertSame(2, $order->items()->count());
        $this->assertStringStartsWith('LAB-', $order->order_no);
    }

    public function test_unapproved_test_cannot_be_ordered(): void
    {
        $test = $this->makeTest('GLU', 'Glukoz', [$this->serum], approved: false);

        $this->actingAsRole('reception');

        $this->postJson('/api/v1/laboratory/orders', [
            'patient_id' => Patient::factory()->create()->id,
            'test_ids' => [$test->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('test_ids');
    }

    public function test_specimen_suggestion_groups_by_type(): void
    {
        $testA = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $testB = $this->makeTest('B', 'Tahlil B', [$this->serum, $this->urine]);

        $order = $this->createOrder([$testA->id, $testB->id]);

        $this->actingAsRole('reception');

        $groups = $this->getJson("/api/v1/laboratory/orders/{$order->id}/specimen-suggestion")
            ->assertOk()
            ->json('data.groups');

        $this->assertCount(2, $groups);

        $serumGroup = collect($groups)->firstWhere('specimen_type_id', $this->serum->id);
        $urineGroup = collect($groups)->firstWhere('specimen_type_id', $this->urine->id);

        $this->assertCount(2, $serumGroup['lab_order_item_ids']);
        $this->assertCount(1, $urineGroup['lab_order_item_ids']);
    }

    public function test_one_order_multiple_specimens_and_one_specimen_multiple_tests(): void
    {
        $testA = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $testB = $this->makeTest('B', 'Tahlil B', [$this->serum]);
        $testC = $this->makeTest('C', 'Tahlil C', [$this->urine]);

        $order = $this->createOrder([$testA->id, $testB->id, $testC->id]);

        $itemA = $order->items()->where('laboratory_test_id', $testA->id)->value('id');
        $itemB = $order->items()->where('laboratory_test_id', $testB->id)->value('id');
        $itemC = $order->items()->where('laboratory_test_id', $testC->id)->value('id');

        $this->createSpecimen($order, $this->serum, [$itemA, $itemB]);
        $this->createSpecimen($order, $this->urine, [$itemC]);

        $this->assertSame(2, $order->specimens()->count());

        $serumSpecimen = $order->specimens()->where('specimen_type_id', $this->serum->id)->first();
        $this->assertSame(2, $serumSpecimen->specimenTests()->count());

        // Her numunede benzersiz barkod
        $barcodes = SpecimenBarcode::query()->pluck('barcode_value');
        $this->assertCount(2, $barcodes);
        $this->assertCount(2, $barcodes->unique());
    }

    public function test_specimen_has_generated_number_and_barcode(): void
    {
        $test = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $order = $this->createOrder([$test->id]);

        $specimen = LabSpecimen::query()->findOrFail($this->createSpecimen($order, $this->serum, [$order->items()->first()->id])['id']);

        $this->assertMatchesRegularExpression('/^SP-\d{6}$/', $specimen->specimen_no);
        $this->assertSame('code128', $specimen->barcode->symbology);
        $this->assertMatchesRegularExpression('/^MBSP\d{8}$/', $specimen->barcode->barcode_value);
    }

    public function test_reprint_uses_same_barcode(): void
    {
        $test = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $order = $this->createOrder([$test->id]);
        $specimenId = $this->createSpecimen($order, $this->serum, [$order->items()->first()->id])['id'];

        $originalBarcode = LabSpecimen::query()->findOrFail($specimenId)->barcode->barcode_value;

        $this->actingAsRole('phlebotomist');

        $this->postJson("/api/v1/specimens/{$specimenId}/reprint")
            ->assertOk()
            ->assertJsonPath('data.barcode_value', $originalBarcode);

        // Yeni barkod ÜRETİLMEZ
        $this->assertSame(1, SpecimenBarcode::query()->where('specimen_id', $specimenId)->count());
    }

    public function test_duplicate_request_does_not_create_duplicate_specimen(): void
    {
        $test = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $order = $this->createOrder([$test->id]);
        $itemId = $order->items()->first()->id;

        $collector = $this->actingAsRole('phlebotomist');

        $payload = [
            'specimen_type_id' => $this->serum->id,
            'lab_order_item_ids' => [$itemId],
        ];

        $first = $this->withHeaders(['Idempotency-Key' => 'ornek-anahtar-1'])
            ->postJson("/api/v1/laboratory/orders/{$order->id}/specimens", $payload)
            ->assertCreated()
            ->json('data');

        // Aynı kullanıcı + aynı anahtar → aynı yanıt, yeni kayıt YOK
        Sanctum::actingAs($collector);
        $second = $this->withHeaders(['Idempotency-Key' => 'ornek-anahtar-1'])
            ->postJson("/api/v1/laboratory/orders/{$order->id}/specimens", $payload)
            ->assertCreated()
            ->json('data');

        $this->assertSame($first['id'], $second['id']);
        $this->assertSame(1, $order->specimens()->count());

        // Farklı anahtar → yeni numune oluşur
        Sanctum::actingAs($collector);
        $third = $this->withHeaders(['Idempotency-Key' => 'ornek-anahtar-2'])
            ->postJson("/api/v1/laboratory/orders/{$order->id}/specimens", $payload)
            ->assertCreated()
            ->json('data');

        $this->assertNotSame($first['id'], $third['id']);
        $this->assertSame(2, $order->specimens()->count());
    }

    public function test_invalid_status_transitions_are_rejected(): void
    {
        $test = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $order = $this->createOrder([$test->id]);
        $specimenId = $this->createSpecimen($order, $this->serum, [$order->items()->first()->id])['id'];

        $this->actingAsRole('phlebotomist');

        // Teslim, toplamadan önce yapılamaz
        $this->postJson("/api/v1/specimens/{$specimenId}/handover")->assertUnprocessable();

        $this->postJson("/api/v1/specimens/{$specimenId}/collect")->assertOk();

        // Aynı numune tekrar toplanamaz
        $this->postJson("/api/v1/specimens/{$specimenId}/collect")->assertUnprocessable();
    }

    public function test_unauthorized_user_cannot_collect(): void
    {
        $test = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $order = $this->createOrder([$test->id]);
        $specimenId = $this->createSpecimen($order, $this->serum, [$order->items()->first()->id])['id'];

        $this->actingAsRole('staff'); // staff: specimens.collect yok

        $this->postJson("/api/v1/specimens/{$specimenId}/collect")->assertForbidden();
    }

    public function test_collection_records_actor_time_and_event(): void
    {
        $test = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $order = $this->createOrder([$test->id]);
        $specimenId = $this->createSpecimen($order, $this->serum, [$order->items()->first()->id])['id'];

        $collector = $this->actingAsRole('phlebotomist');

        $this->postJson("/api/v1/specimens/{$specimenId}/collect", ['notes' => 'Sol kol'])->assertOk();

        $this->assertDatabaseHas('lab_specimens', [
            'id' => $specimenId,
            'status' => 'collected',
            'collected_by' => $collector->id,
        ]);

        $this->assertNotNull(LabSpecimen::query()->findOrFail($specimenId)->collected_at);

        $this->assertDatabaseHas('specimen_collection_events', [
            'specimen_id' => $specimenId,
            'collected_by' => $collector->id,
            'notes' => 'Sol kol',
        ]);

        $this->assertDatabaseHas('specimen_status_history', [
            'specimen_id' => $specimenId,
            'from_status' => 'ready_for_collection',
            'to_status' => 'collected',
        ]);
    }

    public function test_item_collected_only_when_all_its_specimens_collected(): void
    {
        $test = $this->makeTest('A', 'Çift Numuneli', [$this->serum, $this->urine]);

        $order = $this->createOrder([$test->id]);
        $itemId = $order->items()->first()->id;

        $serumSpecimen = $this->createSpecimen($order, $this->serum, [$itemId])['id'];
        $urineSpecimen = $this->createSpecimen($order, $this->urine, [$itemId])['id'];

        $this->actingAsRole('phlebotomist');
        $this->postJson("/api/v1/specimens/{$serumSpecimen}/collect")->assertOk();

        $this->assertSame('pending', $order->items()->findOrFail($itemId)->status);

        $this->postJson("/api/v1/specimens/{$urineSpecimen}/collect")->assertOk();

        $this->assertSame('collected', $order->items()->findOrFail($itemId)->status);
    }

    public function test_handover_completes_order(): void
    {
        $test = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $order = $this->createOrder([$test->id]);
        $specimenId = $this->createSpecimen($order, $this->serum, [$order->items()->first()->id])['id'];

        $this->actingAsRole('phlebotomist');
        $this->postJson("/api/v1/specimens/{$specimenId}/collect")->assertOk();
        $this->postJson("/api/v1/specimens/{$specimenId}/handover")->assertOk();

        $this->assertSame('handed_over', LabSpecimen::query()->findOrFail($specimenId)->status->value);
        $this->assertSame('completed', $order->fresh()->status->value);
    }

    public function test_cancel_specimen_requires_reason_and_keeps_record(): void
    {
        $test = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $order = $this->createOrder([$test->id]);
        $specimenId = $this->createSpecimen($order, $this->serum, [$order->items()->first()->id])['id'];

        $this->actingAsRole('phlebotomist');

        $this->postJson("/api/v1/specimens/{$specimenId}/cancel", [])->assertUnprocessable();

        $this->postJson("/api/v1/specimens/{$specimenId}/cancel", ['reason' => 'Numune hemolizli'])->assertOk();

        // Kayıt silinmez; durum + tarihçe kalır
        $this->assertDatabaseHas('lab_specimens', ['id' => $specimenId, 'status' => 'cancelled']);
        $this->assertDatabaseHas('specimen_status_history', [
            'specimen_id' => $specimenId,
            'to_status' => 'cancelled',
            'reason' => 'Numune hemolizli',
        ]);
        $this->assertDatabaseHas('specimen_barcodes', ['specimen_id' => $specimenId]);
    }

    public function test_collected_specimen_blocks_order_cancel(): void
    {
        $test = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $order = $this->createOrder([$test->id]);
        $specimenId = $this->createSpecimen($order, $this->serum, [$order->items()->first()->id])['id'];

        $this->actingAsRole('phlebotomist');
        $this->postJson("/api/v1/specimens/{$specimenId}/collect")->assertOk();

        $this->actingAsRole('business_admin');
        $this->postJson("/api/v1/laboratory/orders/{$order->id}/cancel", ['reason' => 'x'])
            ->assertUnprocessable();
    }

    public function test_order_without_collected_specimens_can_be_cancelled(): void
    {
        $test = $this->makeTest('A', 'Tahlil A', [$this->serum]);
        $order = $this->createOrder([$test->id]);
        $this->createSpecimen($order, $this->serum, [$order->items()->first()->id]);

        $this->actingAsRole('business_admin');
        $this->postJson("/api/v1/laboratory/orders/{$order->id}/cancel", ['reason' => 'Hasta vazgeçti'])->assertOk();

        $this->assertSame('cancelled', $order->fresh()->status->value);
        $this->assertSame('cancelled', $order->specimens()->first()->status->value);
    }
}
