<?php

namespace App\Modules\Laboratory\Http\Controllers;

use App\Modules\Laboratory\Http\Requests\SpecimenTypeStoreRequest;
use App\Modules\Laboratory\Models\SpecimenType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SpecimenTypeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = SpecimenType::query()->orderBy('name');

        if ($request->query('active') !== null) {
            $query->where('is_active', (bool) $request->query('active'));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(SpecimenTypeStoreRequest $request): JsonResponse
    {
        return response()->json(['data' => SpecimenType::query()->create($request->validated())], 201);
    }

    public function update(SpecimenTypeStoreRequest $request, SpecimenType $type): JsonResponse
    {
        $type->update($request->validated());

        return response()->json(['data' => $type->fresh()]);
    }
}
