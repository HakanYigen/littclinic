<?php

namespace App\Modules\Laboratory\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Laboratory\Enums\LabOrderStatus;
use App\Modules\Laboratory\Models\LaboratoryTest;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabSpecimen;
use App\Modules\Laboratory\Models\TestPanel;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Laboratuvar talebi: tahlil/panel seçimi, numune grubu önerisi ve iptal.
 * Tahlil kataloğu güvenliği: yalnızca aktif + onaylı tahliller talep edilebilir.
 */
class LabOrderService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * @param  array<int, int>  $testIds
     * @param  array<int, int>  $panelIds
     */
    public function create(
        int $patientId,
        array $testIds,
        array $panelIds,
        ?string $notes,
        ?int $appointmentId,
        User $actor,
    ): LabOrder {
        $resolvedTestIds = $this->resolveTestIds($testIds, $panelIds);

        if ($resolvedTestIds === []) {
            throw ValidationException::withMessages(['test_ids' => ['En az bir tahlil veya panel seçmelisiniz.']]);
        }

        $usable = LaboratoryTest::query()
            ->whereIn('id', $resolvedTestIds)
            ->where('is_active', true)
            ->where('is_approved', true)
            ->pluck('id')
            ->all();

        $unusable = array_diff($resolvedTestIds, $usable);

        if ($unusable !== []) {
            $names = LaboratoryTest::query()->whereIn('id', $unusable)->pluck('name')->all();

            throw ValidationException::withMessages([
                'test_ids' => ['Onaylı ve aktif olmayan tahlil talep edilemez: '.implode(', ', $names).'.'],
            ]);
        }

        $order = DB::transaction(function () use ($patientId, $resolvedTestIds, $notes, $appointmentId, $actor): LabOrder {
            $order = LabOrder::query()->create([
                'patient_id' => $patientId,
                'appointment_id' => $appointmentId,
                'status' => LabOrderStatus::Pending,
                'ordered_at' => now(),
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);

            $order->forceFill(['order_no' => sprintf('LAB-%06d', $order->id)])->save();

            foreach ($resolvedTestIds as $testId) {
                $order->items()->create([
                    'laboratory_test_id' => $testId,
                    'status' => 'pending',
                ]);
            }

            return $order;
        });

        $this->audit->record('laboratory.order.create', $order, [
            'order_no' => $order->order_no,
            'test_count' => count($resolvedTestIds),
        ], actor: $actor);

        return $order;
    }

    /**
     * Numune grubu önerisi: her tahlilin numune gereksinimlerine göre tür
     * bazında gruplama. Yetkili personel onaylamadan üretim kuralı sayılmaz
     * (gruplar yalnızca öneridir; oluşturma ayrı bir onay adımıdır).
     *
     * @return array{groups: array<int, array<string, mixed>>, unassigned: array<int, array<string, mixed>>}
     */
    public function suggestSpecimenGroups(LabOrder $order): array
    {
        $order->loadMissing('items.test.specimenRequirements.specimenType');

        $groups = [];
        $unassigned = [];

        foreach ($order->items as $item) {
            if ($item->status === 'cancelled') {
                continue;
            }

            $requirements = $item->test?->specimenRequirements ?? collect();

            if ($requirements->isEmpty()) {
                $unassigned[] = [
                    'lab_order_item_id' => $item->id,
                    'test_name' => $item->test?->name,
                ];

                continue;
            }

            foreach ($requirements as $requirement) {
                $typeId = $requirement->specimen_type_id;

                $groups[$typeId] ??= [
                    'specimen_type_id' => $typeId,
                    'specimen_type_name' => $requirement->specimenType?->name,
                    'lab_order_item_ids' => [],
                    'test_names' => [],
                ];

                $groups[$typeId]['lab_order_item_ids'][] = $item->id;
                $groups[$typeId]['test_names'][] = $item->test?->name;
            }
        }

        foreach ($groups as &$group) {
            $group['lab_order_item_ids'] = array_values(array_unique($group['lab_order_item_ids']));
            $group['test_names'] = array_values(array_unique($group['test_names']));
        }
        unset($group);

        return [
            'groups' => array_values($groups),
            'unassigned' => $unassigned,
        ];
    }

    /**
     * Talep iptali: alınmış numune varsa önce numune süreci ele alınmalı.
     */
    public function cancel(LabOrder $order, ?string $reason, User $actor): LabOrder
    {
        if ($order->status === LabOrderStatus::Cancelled) {
            throw ValidationException::withMessages(['order' => ['Talep zaten iptal edilmiş.']]);
        }

        $collectedExists = $order->specimens()
            ->whereIn('status', ['collected', 'printed', 'handed_over'])
            ->exists();

        if ($collectedExists) {
            throw ValidationException::withMessages([
                'order' => ['Alınmış numune bulunan talep iptal edilemez; numuneleri tek tek iptal edin veya teslim edin.'],
            ]);
        }

        DB::transaction(function () use ($order, $reason, $actor): void {
            foreach ($order->specimens()->whereIn('status', ['pending', 'ready_for_collection'])->get() as $specimen) {
                app(SpecimenService::class)->cancelInternal($specimen, $reason ?? 'Talep iptali', $actor);
            }

            $order->items()->whereNot('status', 'cancelled')->update(['status' => 'cancelled']);
            $order->forceFill(['status' => LabOrderStatus::Cancelled])->save();
        });

        $this->audit->record('laboratory.order.cancel', $order, ['reason' => $reason], actor: $actor);

        return $order->fresh();
    }

    /**
     * @param  array<int, int>  $testIds
     * @param  array<int, int>  $panelIds
     * @return array<int, int>
     */
    private function resolveTestIds(array $testIds, array $panelIds): array
    {
        $panelTestIds = [];

        if ($panelIds !== []) {
            $panelTestIds = TestPanel::query()
                ->whereIn('id', $panelIds)
                ->with('tests:id')
                ->get()
                ->flatMap(fn (TestPanel $panel) => $panel->tests->pluck('id'))
                ->all();
        }

        return collect($testIds)->merge($panelTestIds)->unique()->values()->all();
    }

    /**
     * Talep durumunu numunelere göre yeniden hesaplar (SpecimenService kullanır).
     */
    public function recalculateStatus(LabOrder $order): void
    {
        if ($order->status === LabOrderStatus::Cancelled) {
            return;
        }

        $specimens = $order->specimens()->get();

        if ($specimens->isEmpty()) {
            $order->forceFill(['status' => LabOrderStatus::Pending])->save();

            return;
        }

        $active = $specimens->filter(
            fn (LabSpecimen $specimen) => $specimen->status->value !== 'cancelled'
        );

        // Tüm numuneler iptal edildiyse talep tamamlanmış sayılmaz.
        if ($active->isEmpty()) {
            $order->forceFill(['status' => LabOrderStatus::Pending])->save();

            return;
        }

        $allDone = $active->every(
            fn (LabSpecimen $specimen) => in_array($specimen->status->value, ['handed_over', 'printed'], true)
        );

        $order->forceFill([
            'status' => $allDone ? LabOrderStatus::Completed : LabOrderStatus::InProgress,
        ])->save();
    }
}
