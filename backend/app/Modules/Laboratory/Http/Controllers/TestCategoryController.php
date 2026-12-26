<?php

namespace App\Modules\Laboratory\Http\Controllers;

use App\Modules\Laboratory\Models\TestCategory;
use App\Modules\Services\Http\Requests\CategoryStoreRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

class TestCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => TestCategory::query()->orderBy('name')->get(),
        ]);
    }

    public function store(CategoryStoreRequest $request): JsonResponse
    {
        return response()->json(['data' => TestCategory::query()->create($request->validated())], 201);
    }

    public function update(CategoryStoreRequest $request, TestCategory $category): JsonResponse
    {
        $category->update($request->validated());

        return response()->json(['data' => $category->fresh()]);
    }
}
