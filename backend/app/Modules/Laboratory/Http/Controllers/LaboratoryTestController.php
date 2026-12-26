<?php

namespace App\Modules\Laboratory\Http\Controllers;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Laboratory\Http\Requests\TestStoreRequest;
use App\Modules\Laboratory\Http\Requests\TestUpdateRequest;
use App\Modules\Laboratory\Models\LaboratoryTest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class LaboratoryTestController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = LaboratoryTest::query()->with(['category:id,name', 'specimenRequirements.specimenType:id,code,name'])->orderBy('name');

        if ($search = $request->string('q')->toString()) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
        }

        if ($request->query('approved') !== null) {
            $query->where('is_approved', (bool) $request->query('approved'));
        }

        if ($request->query('active') !== null) {
            $query->where('is_active', (bool) $request->query('active'));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function show(Request $request, LaboratoryTest $test): JsonResponse
    {
        return response()->json([
            'data' => $test->load(['category:id,name', 'specimenRequirements.specimenType:id,code,name', 'preparationInstructions']),
        ]);
    }

    public function store(TestStoreRequest $request): JsonResponse
    {
        $test = DB::transaction(function () use ($request): LaboratoryTest {
            $test = LaboratoryTest::query()->create($request->safe()->except([
                'specimen_type_ids', 'preparation_instructions',
            ]));

            $this->syncSpecimenRequirements($test, $request->input('specimen_type_ids', []));
            $this->syncPreparationInstructions($test, $request->input('preparation_instructions', []));

            return $test;
        });

        $this->audit->record('laboratory.test.create', $test, ['code' => $test->code], actor: $request->user());

        return response()->json(['data' => $test->fresh(['category', 'specimenRequirements'])], 201);
    }

    public function update(TestUpdateRequest $request, LaboratoryTest $test): JsonResponse
    {
        $test = DB::transaction(function () use ($request, $test): LaboratoryTest {
            $test->update($request->safe()->except([
                'specimen_type_ids', 'preparation_instructions',
            ]));

            if ($request->has('specimen_type_ids')) {
                $this->syncSpecimenRequirements($test, $request->input('specimen_type_ids', []));
            }

            if ($request->has('preparation_instructions')) {
                $test->preparationInstructions()->delete();
                $this->syncPreparationInstructions($test, $request->input('preparation_instructions', []));
            }

            return $test;
        });

        $this->audit->record('laboratory.test.update', $test, ['code' => $test->code], actor: $request->user());

        return response()->json(['data' => $test->fresh(['category', 'specimenRequirements', 'preparationInstructions'])]);
    }

    /**
     * Katalog güvenliği: tahlil ancak yetkili kullanıcı onayladıktan sonra
     * taleplerde kullanılabilir (isUsable = aktif + onaylı).
     */
    public function approve(Request $request, LaboratoryTest $test): JsonResponse
    {
        $test->forceFill([
            'is_approved' => true,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ])->save();

        $this->audit->record('laboratory.test.approve', $test, ['code' => $test->code], actor: $request->user());

        return response()->json(['data' => $test->fresh('category')]);
    }

    private function syncSpecimenRequirements(LaboratoryTest $test, array $specimenTypeIds): void
    {
        $test->specimenRequirements()->whereNotIn('specimen_type_id', $specimenTypeIds)->delete();

        foreach (collect($specimenTypeIds)->unique() as $typeId) {
            $test->specimenRequirements()->firstOrCreate(
                ['specimen_type_id' => $typeId],
                ['is_required' => true],
            );
        }
    }

    private function syncPreparationInstructions(LaboratoryTest $test, array $instructions): void
    {
        foreach ($instructions as $index => $instruction) {
            $test->preparationInstructions()->create([
                'instruction' => $instruction['instruction'],
                'sort_order' => $instruction['sort_order'] ?? $index,
            ]);
        }
    }
}
