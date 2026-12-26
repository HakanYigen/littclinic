<?php

namespace App\Modules\Laboratory\Http\Controllers;

use App\Modules\Laboratory\Enums\SpecimenStatus;
use App\Modules\Laboratory\Http\Requests\SpecimenStoreRequest;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabSpecimen;
use App\Modules\Laboratory\Services\LabOrderService;
use App\Modules\Laboratory\Services\SpecimenService;
use App\Modules\Printing\Services\PrintQueueService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

class SpecimenController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly SpecimenService $specimens) {}

    /**
     * Kan alma ekranı: durum/tarih filtreli numune listesi.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('lab_orders.view');

        $query = LabSpecimen::query()
            ->with([
                'order.patient:id,first_name,last_name,patient_no,phone_primary',
                'specimenType:id,code,name',
                'barcode',
                'collector:id,name',
                'specimenTests.orderItem.test:id,code,name',
            ])
            ->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($date = $request->query('date')) {
            $query->whereHas('order', fn ($q) => $q->whereDate('ordered_at', $date));
        }

        if ($patientId = $request->query('patient_id')) {
            $query->whereHas('order', fn ($q) => $q->where('patient_id', (int) $patientId));
        }

        $specimens = $query->limit(200)->get();

        return response()->json([
            'data' => $specimens->map(fn (LabSpecimen $specimen) => $this->specimens->payload($specimen)
                + [
                    'patient' => [
                        'id' => $specimen->order?->patient_id,
                        'full_name' => $specimen->order?->patient?->full_name,
                        'patient_no' => $specimen->order?->patient?->patient_no,
                        'phone_primary' => $specimen->order?->patient?->phone_primary,
                    ],
                    'order_no' => $specimen->order?->order_no,
                ]),
            'statuses' => collect(SpecimenStatus::cases())->map(fn (SpecimenStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ]),
        ]);
    }

    public function show(Request $request, LabSpecimen $specimen): JsonResponse
    {
        $this->authorize('lab_orders.view');

        return response()->json([
            'data' => $this->specimens->payload($specimen) + [
                'patient' => [
                    'id' => $specimen->order?->patient_id,
                    'full_name' => $specimen->order?->patient?->full_name,
                ],
                'order_no' => $specimen->order?->order_no,
                'history' => $specimen->statusHistory()->get()->map(fn ($history) => [
                    'from_status' => $history->from_status,
                    'to_status' => $history->to_status,
                    'reason' => $history->reason,
                    'created_at' => $history->created_at?->toIso8601String(),
                ]),
            ],
        ]);
    }

    /**
     * Talep için numune oluşturma (yetkili personel onayı sonrası).
     * `idempotent` middleware: aynı Idempotency-Key mükerrer numune üretmez.
     */
    public function storeForOrder(SpecimenStoreRequest $request, LabOrder $order): JsonResponse
    {
        $this->authorize('specimens.collect');

        $specimen = $this->specimens->createForOrder(
            $order,
            (int) $request->input('specimen_type_id'),
            array_map('intval', $request->input('lab_order_item_ids', [])),
            $request->user(),
            $request->input('notes'),
        );

        return response()->json(['data' => $this->specimens->payload($specimen)], 201);
    }

    public function collect(Request $request, LabSpecimen $specimen): JsonResponse
    {
        $this->authorize('specimens.collect');

        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);

        $specimen = $this->specimens->collect($specimen, $request->user(), $data['notes'] ?? null);

        return response()->json(['data' => $this->specimens->payload($specimen)]);
    }

    public function handover(Request $request, LabSpecimen $specimen): JsonResponse
    {
        $this->authorize('specimens.status.manage');

        return response()->json(['data' => $this->specimens->payload($this->specimens->handOver($specimen, $request->user()))]);
    }

    /**
     * Numune etiketini baskı kuyruğuna ekler. Yazıcı yoksa 422 "not configured".
     */
    public function print(Request $request, LabSpecimen $specimen): JsonResponse
    {
        $this->authorize('specimens.print');

        $job = app(PrintQueueService::class)
            ->enqueueSpecimenLabel($specimen, $request->user());

        return response()->json([
            'data' => [
                'print_job_id' => $job->id,
                'status' => $job->status,
                'barcode_value' => $job->barcode_value,
            ],
        ], 201);
    }

    /**
     * Yeniden baskı: aynı barcode_value döner; yeni barkod üretilmez.
     * Yapılandırılmış yazıcı varsa YENİ print job açılır.
     */
    public function reprint(Request $request, LabSpecimen $specimen): JsonResponse
    {
        $this->authorize('specimens.reprint');

        $barcode = $this->specimens->reprint($specimen, $request->user());

        $job = null;

        try {
            $job = app(PrintQueueService::class)
                ->enqueueSpecimenLabel($specimen, $request->user());
        } catch (ValidationException) {
            // Yazıcı yapılandırılmamış: barkod yine döner, açıkça bildirilir.
        }

        return response()->json([
            'data' => [
                'barcode_value' => $barcode->barcode_value,
                'symbology' => $barcode->symbology,
                'specimen_id' => $specimen->id,
                'print_job_id' => $job?->id,
                'printer_configured' => $job !== null,
                'note' => $job
                    ? 'Yeniden baskı aynı barkodu kullanır; yeni baskı işi kuyruğa eklendi.'
                    : 'Yeniden baskı aynı barkodu kullanır; yazıcı yapılandırılmadı (not configured).',
            ],
        ]);
    }

    public function cancel(Request $request, LabSpecimen $specimen): JsonResponse
    {
        $this->authorize('specimens.status.manage');

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return response()->json(['data' => $this->specimens->payload($this->specimens->cancel($specimen, $data['reason'], $request->user()))]);
    }

    /**
     * Yaklaşan talep için öneri önizlemesi (numune oluşturmadan).
     */
    public function suggestion(Request $request, LabOrder $order): JsonResponse
    {
        $this->authorize('lab_orders.view');

        return response()->json([
            'data' => app(LabOrderService::class)->suggestSpecimenGroups($order),
        ]);
    }
}
