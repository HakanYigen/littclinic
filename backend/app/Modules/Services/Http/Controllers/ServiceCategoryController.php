<?php

namespace App\Modules\Services\Http\Controllers;

use App\Modules\Services\Http\Requests\CategoryStoreRequest;
use App\Modules\Services\Models\ServiceCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

class ServiceCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => ServiceCategory::query()->orderBy('name')->get(),
        ]);
    }

    public function store(CategoryStoreRequest $request): JsonResponse
    {
        return response()->json(['data' => ServiceCategory::query()->create($request->validated())], 201);
    }

    public function update(CategoryStoreRequest $request, ServiceCategory $category): JsonResponse
    {
        $category->update($request->validated());

        return response()->json(['data' => $category->fresh()]);
    }
}
