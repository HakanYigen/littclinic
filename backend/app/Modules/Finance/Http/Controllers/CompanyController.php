<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Users\Models\Company;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Şirketler dinamiktir (admin panelinden eklenir); kod içinde sabit değildir.
 */
class CompanyController extends Controller
{
    use AuthorizesRequests;

    public function index(): JsonResponse
    {
        $this->authorize('finance.companies.manage');

        return response()->json([
            'data' => Company::query()->orderBy('legal_name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('finance.companies.manage');

        $company = Company::query()->create($this->validated($request));

        return response()->json(['data' => $company], 201);
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        $this->authorize('finance.companies.manage');

        $company->update($this->validated($request, $company));

        return response()->json(['data' => $company->fresh()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Company $company = null): array
    {
        $required = $company ? 'sometimes' : 'required';

        return $request->validate([
            'legal_name' => [$required, 'string', 'max:180'],
            'tax_office' => ['nullable', 'string', 'max:120'],
            'tax_number' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
