<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Modules\Patients\Http\Requests\PatientConsentStoreRequest;
use App\Modules\Patients\Models\Patient;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PatientConsentController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('view', $patient);

        return response()->json([
            'data' => $patient->consents()->orderByDesc('captured_at')->get()->map(fn ($consent) => [
                'id' => $consent->id,
                'consent_type' => $consent->consent_type,
                'status' => $consent->status,
                'captured_at' => $consent->captured_at?->toIso8601String(),
                'source' => $consent->source,
                'policy_version' => $consent->policy_version,
                'evidence' => $consent->evidence,
            ]),
        ]);
    }

    public function store(PatientConsentStoreRequest $request, Patient $patient): JsonResponse
    {
        $this->authorize('update', $patient);

        $consent = $patient->consents()->create([
            'consent_type' => $request->string('consent_type')->toString(),
            'status' => $request->string('status')->toString(),
            'captured_at' => now(),
            'source' => $request->string('source', 'staff')->toString(),
            'policy_version' => $request->string('policy_version')->toString() ?: null,
            'evidence' => $request->input('evidence'),
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $consent->only(['id', 'consent_type', 'status', 'captured_at', 'source', 'policy_version'])], 201);
    }
}
