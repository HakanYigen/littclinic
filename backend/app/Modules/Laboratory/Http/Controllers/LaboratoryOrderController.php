<?php

namespace App\Modules\Laboratory\Http\Controllers;

use App\Modules\Laboratory\Http\Requests\LabOrderStoreRequest;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Services\LabOrderService;
use App\Modules\Laboratory\Services\SpecimenService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class LaboratoryOrderController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly LabOrderService $orders,
        private readonly SpecimenService $specimens,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('lab_orders.view');

        $query = LabOrder::query()
            ->with([
                'patient:id,first_name,last_name,patient_no',
                'items.test:id,code,name',
                'specimens:id,lab_order_id,status',
            ])
            ->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($patientId = $request->query('patient_id')) {
            $query->where('patient_id', (int) $patientId);
        }

        if ($search = $request->string('q')->toString()) {
            $term = '%'.$search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('order_no', 'like', $term)
                    ->orWhereHas('patient', fn ($p) => $p->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term));
            });
        }

        $orders = $query->paginate(20);

        return response()->json([
            'data' => $orders->getCollection()->map(fn (LabOrder $order) => $this->summary($order)),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    public function store(LabOrderStoreRequest $request): JsonResponse
    {
        $this->authorize('lab_orders.create');

        $order = $this->orders->create(
            (int) $request->input('patient_id'),
            array_map('intval', $request->input('test_ids', [])),
            array_map('intval', $request->input('panel_ids', [])),
            $request->input('notes'),
            $request->input('appointment_id') ? (int) $request->input('appointment_id') : null,
            $request->user(),
        );

        return response()->json([
            'data' => $this->detail($order),
        ], 201);
    }

    public function show(Request $request, LabOrder $order): JsonResponse
    {
        $this->authorize('lab_orders.view');

        return response()->json(['data' => $this->detail($order)]);
    }

    public function cancel(Request $request, LabOrder $order): JsonResponse
    {
        $this->authorize('lab_orders.manage');

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $this->orders->cancel($order, $data['reason'] ?? null, $request->user());

        return response()->json(['data' => $this->detail($order->fresh())]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(LabOrder $order): array
    {
        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'patient' => [
                'id' => $order->patient_id,
                'full_name' => $order->patient?->full_name,
                'patient_no' => $order->patient?->patient_no,
            ],
            'status' => ['value' => $order->status->value, 'label' => $order->status->label()],
            'ordered_at' => $order->ordered_at?->toIso8601String(),
            'test_count' => $order->items->count(),
            'specimen_count' => $order->specimens->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(LabOrder $order): array
    {
        $order->load([
            'patient:id,first_name,last_name,patient_no,phone_primary',
            'items.test:id,code,name',
            'specimens.specimenType:id,code,name',
            'specimens.barcode',
            'specimens.collector:id,name',
            'specimens.specimenTests.orderItem.test:id,code,name',
        ]);

        $suggestion = $this->orders->suggestSpecimenGroups($order);

        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'patient' => [
                'id' => $order->patient_id,
                'full_name' => $order->patient?->full_name,
                'patient_no' => $order->patient?->patient_no,
                'phone_primary' => $order->patient?->phone_primary,
            ],
            'status' => ['value' => $order->status->value, 'label' => $order->status->label()],
            'ordered_at' => $order->ordered_at?->toIso8601String(),
            'notes' => $order->notes,
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'test_id' => $item->laboratory_test_id,
                'code' => $item->test?->code,
                'name' => $item->test?->name,
                'status' => $item->status,
            ])->values(),
            'specimens' => $order->specimens->map(fn ($specimen) => $this->specimens->payload($specimen))->values(),
            'specimen_suggestion' => $suggestion,
        ];
    }
}
