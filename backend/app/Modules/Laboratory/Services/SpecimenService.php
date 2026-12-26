<?php

namespace App\Modules\Laboratory\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Laboratory\Enums\SpecimenStatus;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabOrderItem;
use App\Modules\Laboratory\Models\LabSpecimen;
use App\Modules\Laboratory\Models\SpecimenBarcode;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Numune yaşam döngüsü: oluşturma (barkod üretimi), kan alma, teslim,
 * yeniden baskı ve iptal. Barkod numuneyi tanımlar; bir numunede birden
 * fazla tahlil, bir talepte birden fazla numune olabilir.
 *
 * Durum geçişleri SpecimenStatus tarafından tanımlıdır; uygunsuz geçiş
 * reddedilir. Baskı süreci (Faz 5) durum değiştirse de kan alma kaydını
 * geri almaz.
 */
class SpecimenService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly LabOrderService $orders,
    ) {}

    /**
     * @param  array<int, int>  $orderItemIds
     */
    public function createForOrder(
        LabOrder $order,
        int $specimenTypeId,
        array $orderItemIds,
        User $actor,
        ?string $notes = null,
    ): LabSpecimen {
        if ($order->status->value === 'cancelled') {
            throw ValidationException::withMessages(['order' => ['İptal edilmiş talebe numune eklenemez.']]);
        }

        $items = $order->items()
            ->whereIn('id', $orderItemIds)
            ->where('status', '<>', 'cancelled')
            ->get();

        if ($items->count() !== count(array_unique($orderItemIds))) {
            throw ValidationException::withMessages([
                'lab_order_item_ids' => ['Seçilen tahliller bu talebe ait değil veya iptal edilmiş.'],
            ]);
        }

        $specimen = DB::transaction(function () use ($order, $specimenTypeId, $items, $actor, $notes): LabSpecimen {
            $specimen = $order->specimens()->create([
                'specimen_type_id' => $specimenTypeId,
                'status' => SpecimenStatus::ReadyForCollection,
                'notes' => $notes,
            ]);

            // Numune numarası ve barkod numuneden türetilir → çakışmasız ve
            // yeniden baskıda AYNI değer kullanılır.
            $specimen->forceFill([
                'specimen_no' => sprintf('SP-%06d', $specimen->id),
            ])->save();

            SpecimenBarcode::query()->create([
                'specimen_id' => $specimen->id,
                'barcode_value' => sprintf('MBSP%08d', $specimen->id),
                'symbology' => 'code128',
                'issued_at' => now(),
                'is_active' => true,
            ]);

            foreach ($items as $item) {
                $specimen->specimenTests()->create([
                    'lab_order_item_id' => $item->id,
                ]);
            }

            $specimen->statusHistory()->create([
                'from_status' => null,
                'to_status' => SpecimenStatus::ReadyForCollection->value,
                'changed_by' => $actor->id,
                'reason' => 'Numune oluşturuldu',
            ]);

            return $specimen;
        });

        $this->orders->recalculateStatus($order);

        $this->audit->record('laboratory.specimen.create', $specimen, [
            'specimen_no' => $specimen->specimen_no,
            'test_count' => $items->count(),
            'specimen_type_id' => $specimenTypeId,
        ], actor: $actor);

        return $specimen->fresh();
    }

    public function collect(LabSpecimen $specimen, User $actor, ?string $notes = null): LabSpecimen
    {
        $this->transition($specimen, SpecimenStatus::Collected, $actor, 'Kan alma');

        DB::transaction(function () use ($specimen, $actor, $notes): void {
            $collectedAt = now();

            $specimen->forceFill([
                'collected_at' => $collectedAt,
                'collected_by' => $actor->id,
            ])->save();

            $specimen->collectionEvents()->create([
                'collected_at' => $collectedAt,
                'collected_by' => $actor->id,
                'notes' => $notes,
            ]);

            $this->markItemsCollected($specimen);
        });

        $this->orders->recalculateStatus($specimen->order);

        $this->audit->record('laboratory.specimen.collect', $specimen, ['specimen_no' => $specimen->specimen_no], actor: $actor);

        return $specimen->fresh();
    }

    public function handOver(LabSpecimen $specimen, User $actor): LabSpecimen
    {
        $this->transition($specimen, SpecimenStatus::HandedOver, $actor, 'Laboratuvara teslim');

        $this->orders->recalculateStatus($specimen->order);

        return $specimen->fresh();
    }

    /**
     * Yeniden baskı: YENİ barkod ÜRETİLMEZ; mevcut barcode_value döner ve
     * tarihçeye istek kaydı yazılır. Gerçek baskı işi Faz 5 printer ajanında.
     */
    public function reprint(LabSpecimen $specimen, User $actor): SpecimenBarcode
    {
        $barcode = $specimen->barcode;

        if (! $barcode) {
            throw ValidationException::withMessages(['specimen' => ['Bu numune için aktif barkod bulunamadı.']]);
        }

        $specimen->statusHistory()->create([
            'from_status' => $specimen->status->value,
            'to_status' => $specimen->status->value,
            'changed_by' => $actor->id,
            'reason' => 'Yeniden baskı istendi (aynı barkod: '.$barcode->barcode_value.')',
        ]);

        $this->audit->record('laboratory.specimen.reprint', $specimen, [
            'barcode_value' => $barcode->barcode_value,
        ], actor: $actor);

        return $barcode;
    }

    /**
     * İptal: kayıt silinmez; durum + gerekçe + tarihçe.
     */
    public function cancel(LabSpecimen $specimen, string $reason, User $actor): LabSpecimen
    {
        $this->cancelInternal($specimen, $reason, $actor);

        $this->orders->recalculateStatus($specimen->order);

        return $specimen->fresh();
    }

    public function cancelInternal(LabSpecimen $specimen, string $reason, User $actor): void
    {
        $this->transition($specimen, SpecimenStatus::Cancelled, $actor, $reason);
    }

    /**
     * Talep detayında gösterilen numune çıktısı.
     *
     * @return array<string, mixed>
     */
    public function payload(LabSpecimen $specimen): array
    {
        $specimen->loadMissing([
            'specimenType',
            'barcode',
            'collector:id,name',
            'specimenTests.orderItem.test:id,code,name',
        ]);

        return [
            'id' => $specimen->id,
            'specimen_no' => $specimen->specimen_no,
            'status' => [
                'value' => $specimen->status->value,
                'label' => $specimen->status->label(),
            ],
            'specimen_type' => [
                'id' => $specimen->specimenType?->id,
                'code' => $specimen->specimenType?->code,
                'name' => $specimen->specimenType?->name,
            ],
            'barcode' => $specimen->barcode ? [
                'value' => $specimen->barcode->barcode_value,
                'symbology' => $specimen->barcode->symbology,
                'issued_at' => $specimen->barcode->issued_at?->toIso8601String(),
            ] : null,
            'collected_at' => $specimen->collected_at?->toIso8601String(),
            'collected_by' => $specimen->collector?->name,
            'tests' => $specimen->specimenTests->map(fn ($specimenTest) => [
                'id' => $specimenTest->orderItem?->test?->id,
                'code' => $specimenTest->orderItem?->test?->code,
                'name' => $specimenTest->orderItem?->test?->name,
            ])->values(),
            'notes' => $specimen->notes,
            'latest_print_job' => $this->latestPrintJobPayload($specimen),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function latestPrintJobPayload(LabSpecimen $specimen): ?array
    {
        $job = $specimen->latestPrintJob();

        if (! $job) {
            return null;
        }

        return [
            'id' => $job->id,
            'status' => $job->status,
            'attempts_count' => $job->attempts_count,
            'last_error' => $job->last_error,
            'printed_at' => $job->printed_at?->toIso8601String(),
            'created_at' => $job->created_at?->toIso8601String(),
        ];
    }

    private function markItemsCollected(LabSpecimen $specimen): void
    {
        $itemIds = $specimen->specimenTests()->pluck('lab_order_item_id');

        foreach (LabOrderItem::query()->whereIn('id', $itemIds)->get() as $item) {
            // Tahlilin gerektirdiği TÜM numuneler toplandıysa tahlil "alındı" olur.
            $openSpecimens = $item->specimenTests()
                ->whereHas('specimen', fn ($q) => $q->whereNotIn('status', ['collected', 'printed', 'handed_over', 'cancelled']))
                ->exists();

            if (! $openSpecimens) {
                $item->forceFill(['status' => LabOrderItem::STATUS_COLLECTED])->save();
            }
        }
    }

    private function transition(LabSpecimen $specimen, SpecimenStatus $target, User $actor, string $reason): void
    {
        $from = $specimen->status;

        if (! $from->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'specimen' => ["'{$from->label()}' durumundaki numune '{$target->label()}' durumuna alınamaz."],
            ]);
        }

        DB::transaction(function () use ($specimen, $from, $target, $actor, $reason): void {
            $specimen->forceFill(['status' => $target])->save();

            $specimen->statusHistory()->create([
                'from_status' => $from->value,
                'to_status' => $target->value,
                'changed_by' => $actor->id,
                'reason' => $reason,
            ]);
        });
    }
}
