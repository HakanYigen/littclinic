<?php

namespace App\Modules\Laboratory\Http\Controllers;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Laboratory\Http\Requests\TestPanelStoreRequest;
use App\Modules\Laboratory\Models\TestPanel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class TestPanelController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = TestPanel::query()->with('tests:id,code,name')->orderBy('name');

        if ($request->query('approved') !== null) {
            $query->where('is_approved', (bool) $request->query('approved'));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(TestPanelStoreRequest $request): JsonResponse
    {
        $panel = DB::transaction(function () use ($request): TestPanel {
            $panel = TestPanel::query()->create($request->safe()->except('test_ids'));

            $panel->tests()->sync($request->input('test_ids', []));

            return $panel;
        });

        $this->audit->record('laboratory.panel.create', $panel, ['code' => $panel->code], actor: $request->user());

        return response()->json(['data' => $panel->load('tests')], 201);
    }

    public function update(TestPanelStoreRequest $request, TestPanel $panel): JsonResponse
    {
        DB::transaction(function () use ($request, $panel): void {
            $panel->update($request->safe()->except('test_ids'));

            if ($request->has('test_ids')) {
                $panel->tests()->sync($request->input('test_ids', []));
            }
        });

        return response()->json(['data' => $panel->fresh('tests')]);
    }

    public function approve(Request $request, TestPanel $panel): JsonResponse
    {
        $panel->forceFill([
            'is_approved' => true,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ])->save();

        $this->audit->record('laboratory.panel.approve', $panel, ['code' => $panel->code], actor: $request->user());

        return response()->json(['data' => $panel->fresh('tests')]);
    }
}
