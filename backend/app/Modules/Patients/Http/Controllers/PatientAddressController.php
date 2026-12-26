<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Modules\Patients\Http\Requests\PatientAddressStoreRequest;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientAddress;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class PatientAddressController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('view', $patient);

        return response()->json([
            'data' => $patient->addresses()->orderByDesc('is_primary')->orderBy('id')->get(),
        ]);
    }

    public function store(PatientAddressStoreRequest $request, Patient $patient): JsonResponse
    {
        $this->authorize('update', $patient);

        $data = $request->validated();
        $isPrimary = (bool) ($data['is_primary'] ?? false);

        $address = DB::transaction(function () use ($patient, $data, $isPrimary): PatientAddress {
            if ($isPrimary) {
                $patient->addresses()->where('is_primary', true)->update(['is_primary' => false]);
            }

            return $patient->addresses()->create([
                'label' => $data['label'] ?? 'home',
                'address_line' => $data['address_line'],
                'city' => $data['city'] ?? null,
                'district' => $data['district'] ?? null,
                'postal_code' => $data['postal_code'] ?? null,
                'is_primary' => $isPrimary,
                'is_active' => true,
            ]);
        });

        return response()->json(['data' => $address], 201);
    }

    public function update(PatientAddressStoreRequest $request, Patient $patient, PatientAddress $address): JsonResponse
    {
        $this->authorize('update', $patient);

        abort_unless($address->patient_id === $patient->id, 404);

        $data = $request->validated();

        DB::transaction(function () use ($patient, $address, $data): void {
            if (array_key_exists('is_primary', $data) && $data['is_primary']) {
                $patient->addresses()->where('is_primary', true)->update(['is_primary' => false]);
            }

            $address->forceFill([
                'label' => $data['label'] ?? $address->label,
                'address_line' => $data['address_line'] ?? $address->address_line,
                'city' => array_key_exists('city', $data) ? $data['city'] : $address->city,
                'district' => array_key_exists('district', $data) ? $data['district'] : $address->district,
                'postal_code' => array_key_exists('postal_code', $data) ? $data['postal_code'] : $address->postal_code,
                'is_primary' => (bool) ($data['is_primary'] ?? $address->is_primary),
            ])->save();
        });

        return response()->json(['data' => $address->fresh()]);
    }
}
