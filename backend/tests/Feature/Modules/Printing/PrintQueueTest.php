<?php

namespace Tests\Feature\Modules\Printing;

use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabSpecimen;
use App\Modules\Laboratory\Models\SpecimenBarcode;
use App\Modules\Laboratory\Models\SpecimenType;
use App\Modules\Patients\Models\Patient;
use App\Modules\Printing\Models\PrinterDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FAZ 5 baskı kuyruğu testleri (mock agent; gerçek yazıcı YOK →
 * hardware validation pending):
 * - yazıcı yoksa "not configured"
 * - claim/ack akışı, retry, idempotent ack
 * - baskı hatası kan alma kaydını geri almaz
 * - yeniden baskı aynı barkod + yeni iş
 */
class PrintQueueTest extends TestCase
{
    use RefreshDatabase;

    private function makeSpecimen(): LabSpecimen
    {
        $order = LabOrder::query()->create([
            'patient_id' => Patient::factory()->create()->id,
            'status' => 'in_progress',
            'ordered_at' => now(),
        ]);
        $order->forceFill(['order_no' => 'LAB-T'.$order->id])->save();

        $type = SpecimenType::query()->firstOrCreate(['code' => 'SERUM'], ['name' => 'Serum']);

        $specimen = $order->specimens()->create([
            'specimen_type_id' => $type->id,
            'status' => 'collected',
            'collected_at' => now(),
        ]);
        $specimen->forceFill(['specimen_no' => sprintf('SP-T%05d', $specimen->id)])->save();

        SpecimenBarcode::query()->create([
            'specimen_id' => $specimen->id,
            'barcode_value' => sprintf('MBSPT%07d', $specimen->id),
            'symbology' => 'code128',
            'issued_at' => now(),
            'is_active' => true,
        ]);

        return $specimen->fresh();
    }

    /**
     * @return array{0: PrinterDevice, 1: string}
     */
    private function makeDevice(): array
    {
        $this->actingAsRole('business_admin');

        $response = $this->postJson('/api/v1/printer-devices', [
            'name' => 'Zebra TLP 2844',
            'code' => 'ZEBRA-'.uniqid(),
            'queue_name' => 'ZDesigner TLP 2844',
        ])->assertCreated();

        return [PrinterDevice::query()->findOrFail($response->json('data.id')), $response->json('data.agent_token')];
    }

    /**
     * @return array<string, string>
     */
    private function agentHeaders(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    private function enqueueJob(LabSpecimen $specimen): int
    {
        $this->actingAsRole('phlebotomist');

        return $this->postJson("/api/v1/specimens/{$specimen->id}/print")->assertCreated()->json('data.print_job_id');
    }

    public function test_print_without_printer_returns_not_configured(): void
    {
        $this->actingAsRole('phlebotomist');
        $specimen = $this->makeSpecimen();

        $this->postJson("/api/v1/specimens/{$specimen->id}/print")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('printer');
    }

    public function test_device_token_is_shown_once_and_stored_hashed(): void
    {
        [$device, $token] = $this->makeDevice();

        $this->assertSame(hash('sha256', $token), $device->agent_token_hash);

        $list = $this->getJson('/api/v1/printer-devices')->assertOk()->json('data.0');

        $this->assertArrayNotHasKey('agent_token', $list);
        $this->assertArrayNotHasKey('agent_token_hash', $list);
    }

    public function test_agent_claim_and_successful_ack_marks_specimen_printed(): void
    {
        [, $token] = $this->makeDevice();
        $specimen = $this->makeSpecimen();
        $jobId = $this->enqueueJob($specimen);

        $claim = $this->withHeaders($this->agentHeaders($token))
            ->postJson('/api/v1/printer/agent/claim')
            ->assertOk()
            ->json('data');

        $this->assertSame($jobId, $claim['id']);
        $this->assertStringContainsString($specimen->barcode->barcode_value, $claim['payload']);
        $this->assertStringContainsString('P1', $claim['payload']);

        $this->withHeaders($this->agentHeaders($token))
            ->postJson("/api/v1/printer/agent/jobs/{$jobId}/ack", ['success' => true, 'agent_version' => '0.1.0'])
            ->assertOk()
            ->assertJsonPath('data.status', 'printed');

        $this->assertSame('printed', $specimen->fresh()->status->value);
        $this->assertDatabaseHas('print_job_attempts', ['print_job_id' => $jobId, 'status' => 'success']);
        $this->assertDatabaseHas('specimen_status_history', [
            'specimen_id' => $specimen->id,
            'to_status' => 'printed',
        ]);
    }

    public function test_ack_failure_requeues_job_and_keeps_collection_record(): void
    {
        [, $token] = $this->makeDevice();
        $specimen = $this->makeSpecimen();
        $jobId = $this->enqueueJob($specimen);

        $this->withHeaders($this->agentHeaders($token))->postJson('/api/v1/printer/agent/claim')->assertOk();

        $this->withHeaders($this->agentHeaders($token))
            ->postJson("/api/v1/printer/agent/jobs/{$jobId}/ack", ['success' => false, 'error' => 'Yazıcı çevrimdışı'])
            ->assertOk()
            ->assertJsonPath('data.status', 'queued');

        // Baskı hatası kan alma kaydını geri almadı
        $fresh = $specimen->fresh();
        $this->assertSame('collected', $fresh->status->value);
        $this->assertNotNull($fresh->collected_at);

        $this->assertDatabaseHas('print_jobs', [
            'id' => $jobId,
            'status' => 'queued',
            'attempts_count' => 1,
            'last_error' => 'Yazıcı çevrimdışı',
        ]);
    }

    public function test_three_failures_mark_job_failed(): void
    {
        [, $token] = $this->makeDevice();
        $specimen = $this->makeSpecimen();
        $jobId = $this->enqueueJob($specimen);

        for ($i = 1; $i <= 3; $i++) {
            $this->withHeaders($this->agentHeaders($token))->postJson('/api/v1/printer/agent/claim')->assertOk();
            $this->withHeaders($this->agentHeaders($token))
                ->postJson("/api/v1/printer/agent/jobs/{$jobId}/ack", ['success' => false, 'error' => 'Deneme '.$i]);
        }

        $this->assertDatabaseHas('print_jobs', ['id' => $jobId, 'status' => 'failed', 'attempts_count' => 3]);
        $this->assertSame('collected', $specimen->fresh()->status->value);
        $this->assertDatabaseCount('print_job_attempts', 3);
    }

    public function test_duplicate_ack_is_idempotent(): void
    {
        [, $token] = $this->makeDevice();
        $specimen = $this->makeSpecimen();
        $jobId = $this->enqueueJob($specimen);

        $this->withHeaders($this->agentHeaders($token))->postJson('/api/v1/printer/agent/claim')->assertOk();

        $this->withHeaders($this->agentHeaders($token))
            ->postJson("/api/v1/printer/agent/jobs/{$jobId}/ack", ['success' => true])
            ->assertOk();

        // Aynı iş tekrar ack edilirse yeni deneme yazılmaz (mükerrer baskı önleme)
        $this->withHeaders($this->agentHeaders($token))
            ->postJson("/api/v1/printer/agent/jobs/{$jobId}/ack", ['success' => true])
            ->assertOk()
            ->assertJsonPath('data.already_final', true);

        $this->assertDatabaseCount('print_job_attempts', 1);
    }

    public function test_reprint_creates_new_job_with_same_barcode(): void
    {
        [, $token] = $this->makeDevice();
        $specimen = $this->makeSpecimen();
        $firstJob = $this->enqueueJob($specimen);

        $this->withHeaders($this->agentHeaders($token))->postJson('/api/v1/printer/agent/claim')->assertOk();
        $this->withHeaders($this->agentHeaders($token))
            ->postJson("/api/v1/printer/agent/jobs/{$firstJob}/ack", ['success' => true])
            ->assertOk();

        $barcode = $specimen->barcode->barcode_value;

        $this->actingAsRole('phlebotomist');

        $response = $this->postJson("/api/v1/specimens/{$specimen->id}/reprint")
            ->assertOk()
            ->assertJsonPath('data.barcode_value', $barcode)
            ->assertJsonPath('data.printer_configured', true);

        $secondJob = $response->json('data.print_job_id');

        $this->assertNotSame($firstJob, $secondJob);
        $this->assertDatabaseCount('print_jobs', 2);
        // Aynı barkod: yeni barkod kaydı üretilmedi
        $this->assertSame(1, SpecimenBarcode::query()->where('specimen_id', $specimen->id)->count());
    }

    public function test_agent_requires_valid_token(): void
    {
        $this->postJson('/api/v1/printer/agent/claim')->assertUnauthorized();

        $this->withHeaders(['Authorization' => 'Bearer gecersiz-token'])
            ->postJson('/api/v1/printer/agent/claim')
            ->assertUnauthorized();
    }

    public function test_heartbeat_marks_device_online(): void
    {
        [$device, $token] = $this->makeDevice();

        $this->assertFalse($device->is_online);

        $this->withHeaders($this->agentHeaders($token))
            ->postJson('/api/v1/printer/agent/heartbeat', ['agent_version' => '0.1.0'])
            ->assertOk();

        $fresh = $device->fresh();
        $this->assertTrue($fresh->is_online);
        $this->assertNotNull($fresh->last_seen_at);
    }

    public function test_test_print_creates_printable_job(): void
    {
        [$device, $token] = $this->makeDevice();

        $this->postJson("/api/v1/printer-devices/{$device->id}/test-print")->assertCreated();

        $claim = $this->withHeaders($this->agentHeaders($token))
            ->postJson('/api/v1/printer/agent/claim')
            ->assertOk()
            ->json('data');

        $this->assertStringContainsString('TEST BASKI', $claim['payload']);
    }

    public function test_claim_is_exclusive_and_returns_204_when_empty(): void
    {
        [, $token] = $this->makeDevice();

        $first = $this->makeSpecimen();
        $second = $this->makeSpecimen();

        $firstJob = $this->enqueueJob($first);
        $secondJob = $this->enqueueJob($second);

        $claimedA = $this->withHeaders($this->agentHeaders($token))->postJson('/api/v1/printer/agent/claim')->json('data.id');
        $claimedB = $this->withHeaders($this->agentHeaders($token))->postJson('/api/v1/printer/agent/claim')->json('data.id');

        $this->assertSame([$firstJob, $secondJob], [$claimedA, $claimedB]);
        $this->assertNotSame($claimedA, $claimedB);

        $this->withHeaders($this->agentHeaders($token))->postJson('/api/v1/printer/agent/claim')->assertNoContent();
    }

    public function test_queue_permissions(): void
    {
        $this->actingAsRole('staff');
        $this->getJson('/api/v1/print-jobs')->assertForbidden();
        $this->postJson('/api/v1/printer-devices', ['name' => 'X', 'code' => 'X1'])->assertForbidden();

        $this->actingAsRole('phlebotomist');
        $this->getJson('/api/v1/print-jobs')->assertOk();
        $this->postJson('/api/v1/printer-devices', ['name' => 'X', 'code' => 'X2'])->assertForbidden();
    }
}
