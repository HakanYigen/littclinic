<?php

namespace App\Modules\Printing\Http\Controllers;

use App\Modules\Printing\Models\PrintJob;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PrintJobController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('printing.jobs.view');

        $query = PrintJob::query()
            ->with(['printerDevice:id,name', 'specimen:id,specimen_no,lab_order_id', 'attempts'])
            ->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($specimenId = $request->query('specimen_id')) {
            $query->where('specimen_id', (int) $specimenId);
        }

        $jobs = $query->limit(100)->get();

        return response()->json([
            'data' => $jobs->map(fn (PrintJob $job) => [
                'id' => $job->id,
                'print_type' => $job->print_type,
                'status' => $job->status,
                'barcode_value' => $job->barcode_value,
                'specimen_no' => $job->specimen?->specimen_no,
                'printer' => $job->printerDevice?->name,
                'attempts_count' => $job->attempts_count,
                'last_error' => $job->last_error,
                'created_at' => $job->created_at?->toIso8601String(),
                'printed_at' => $job->printed_at?->toIso8601String(),
                'attempts' => $job->attempts->map(fn ($attempt) => [
                    'status' => $attempt->status,
                    'error' => $attempt->error,
                    'created_at' => $attempt->created_at?->toIso8601String(),
                ]),
            ]),
        ]);
    }
}
