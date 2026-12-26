<?php

namespace App\Modules\Printing\Http\Controllers;

use App\Modules\Printing\Models\PrinterDevice;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Services\PrintQueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Printer agent API'si (cihaz token'ı ile; kullanıcı oturumu yok).
 */
class PrinterAgentController extends Controller
{
    public function __construct(private readonly PrintQueueService $queue) {}

    public function heartbeat(Request $request): JsonResponse
    {
        /** @var PrinterDevice $device */
        $device = $request->attributes->get('printer_device');

        $data = $request->validate([
            'agent_version' => ['nullable', 'string', 'max:40'],
            'queue_name' => ['nullable', 'string', 'max:160'],
        ]);

        $device->forceFill([
            'is_online' => true,
            'last_seen_at' => now(),
            'queue_name' => $data['queue_name'] ?? $device->queue_name,
        ])->save();

        return response()->json([
            'data' => [
                'device_id' => $device->id,
                'name' => $device->name,
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }

    public function claim(Request $request): JsonResponse
    {
        /** @var PrinterDevice $device */
        $device = $request->attributes->get('printer_device');

        $device->forceFill(['is_online' => true, 'last_seen_at' => now()])->save();

        $job = $this->queue->claim($device);

        if (! $job) {
            return response()->json(['data' => null], 204);
        }

        return response()->json([
            'data' => [
                'id' => $job->id,
                'print_type' => $job->print_type,
                'payload' => $job->payload,
                'barcode_value' => $job->barcode_value,
                'attempt' => $job->attempts_count + 1,
            ],
        ]);
    }

    public function ack(Request $request, PrintJob $job): JsonResponse
    {
        /** @var PrinterDevice $device */
        $device = $request->attributes->get('printer_device');

        abort_unless($job->printer_device_id === $device->id, 404);

        $data = $request->validate([
            'success' => ['required', 'boolean'],
            'error' => ['nullable', 'string', 'max:500'],
            'agent_version' => ['nullable', 'string', 'max:40'],
        ]);

        $result = $this->queue->acknowledge(
            $job,
            $device,
            (bool) $data['success'],
            $data['error'] ?? null,
            $data['agent_version'] ?? null,
        );

        return response()->json([
            'data' => [
                'job_id' => $result['job']->id,
                'status' => $result['job']->status,
                'already_final' => $result['already_final'],
            ],
        ]);
    }
}
