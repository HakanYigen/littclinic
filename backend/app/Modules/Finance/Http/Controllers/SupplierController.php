<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Http\Requests\SupplierStoreRequest;
use App\Modules\Finance\Models\Supplier;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

class SupplierController extends Controller
{
    use AuthorizesRequests;

    public function index(): JsonResponse
    {
        $this->authorize('finance.expenses.view');

        $suppliers = Supplier::query()->orderBy('name')->get()->map(fn (Supplier $supplier) => [
            'id' => $supplier->id,
            'name' => $supplier->name,
            'contact_name' => $supplier->contact_name,
            'phone' => $supplier->phone,
            'email' => $supplier->email,
            'tax_office' => $supplier->tax_office,
            'tax_number' => $supplier->tax_number,
            'is_active' => $supplier->is_active,
            'remaining_debt' => $supplier->remainingDebt(),
        ]);

        return response()->json(['data' => $suppliers]);
    }

    public function store(SupplierStoreRequest $request): JsonResponse
    {
        $this->authorize('finance.suppliers.manage');

        return response()->json(['data' => Supplier::query()->create($request->validated())], 201);
    }

    public function update(SupplierStoreRequest $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('finance.suppliers.manage');

        $supplier->update($request->validated());

        return response()->json(['data' => $supplier->fresh()]);
    }
}
