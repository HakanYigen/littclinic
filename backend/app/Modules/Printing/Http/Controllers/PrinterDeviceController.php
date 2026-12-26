<?php

namespace App\Modules\Printing\Http\Controllers;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Printing\Models\PrinterDevice;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Services\PrintQueueService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

class PrinterDeviceController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly PrintQueueService $queue,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('printing.jobs.view');

        $devices = PrinterDevice::query()->orderBy('name')->get();

        return response()->json([
            'data' => $devices->map(fn (PrinterDevice $device) => $this->devicePayload($device)),
        ]);
    }

    /**
     * Yeni cihaz: agent token'ı YALNIZCA bu yanıtta bir kez gösterilir.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('printing.devices.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:60', 'alpha_dash'],
            'queue_name' => ['nullable', 'string', 'max:160'],
            'driver' => ['nullable', 'in:epl2'],
            'dpi' => ['nullable', 'integer', 'in:203'],
            'label_width_mm' => ['nullable', 'integer', 'min:10', 'max:110'],
            'label_length_mm' => ['nullable', 'integer', 'min:10', 'max:200'],
        ]);

        $plainToken = Str::random(48);

        $device = PrinterDevice::query()->create([
            'name' => $data['name'],
            'code' => $data['code'],
            'driver' => $data['driver'] ?? PrinterDevice::DRIVER_EPL2,
            'queue_name' => $data['queue_name'] ?? null,
            'agent_token_hash' => hash('sha256', $plainToken),
            'is_active' => true,
            'dpi' => $data['dpi'] ?? 203,
            'label_width_mm' => $data['label_width_mm'] ?? 25,
            'label_length_mm' => $data['label_length_mm'] ?? 50,
            'created_by' => $request->user()->id,
        ]);

        $this->audit->record('printing.device.create', $device, ['code' => $device->code], actor: $request->user());

        return response()->json([
            'data' => $this->devicePayload($device) + [
                'agent_token' => $plainToken,
                'agent_token_note' => 'Bu token yalnızca bir kez gösterilir; printer agent yapılandırmasına kaydedin.',
            ],
        ], 201);
    }

    public function update(Request $request, PrinterDevice $device): JsonResponse
    {
        $this->authorize('printing.devices.manage');

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'queue_name' => ['nullable', 'string', 'max:160'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $device->update($data);

        return response()->json(['data' => $this->devicePayload($device->fresh())]);
    }

    public function testPrint(Request $request, PrinterDevice $device): JsonResponse
    {
        $this->authorize('printing.devices.manage');

        $job = $this->queue->enqueueTestPrint($device, $request->user());

        return response()->json(['data' => $this->jobPayload($job)], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function devicePayload(PrinterDevice $device): array
    {
        return [
            'id' => $device->id,
            'name' => $device->name,
            'code' => $device->code,
            'driver' => $device->driver,
            'queue_name' => $device->queue_name,
            'is_online' => $device->is_online,
            'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            'is_active' => $device->is_active,
            'dpi' => $device->dpi,
            'label_width_mm' => $device->label_width_mm,
            'label_length_mm' => $device->label_length_mm,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function jobPayload(PrintJob $job): array
    {
        return [
            'id' => $job->id,
            'print_type' => $job->print_type,
            'status' => $job->status,
            'barcode_value' => $job->barcode_value,
            'attempts_count' => $job->attempts_count,
            'created_at' => $job->created_at?->toIso8601String(),
        ];
    }
}
