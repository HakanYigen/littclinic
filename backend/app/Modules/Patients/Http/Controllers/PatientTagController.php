<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientTag;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class PatientTagController extends Controller
{
    use AuthorizesRequests;

    public function index(): JsonResponse
    {
        $this->authorize('view', Patient::class);

        return response()->json(['data' => PatientTag::query()->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('update', Patient::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:9'],
        ]);

        $tag = PatientTag::query()->firstOrCreate(['name' => $data['name']], ['color' => $data['color'] ?? null]);

        return response()->json(['data' => $tag], 201);
    }

    public function attach(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('update', $patient);

        $data = $request->validate([
            'tag_id' => ['required', Rule::exists('patient_tags', 'id')],
        ]);

        $patient->tags()->syncWithoutDetaching([$data['tag_id']]);

        return response()->json(['data' => $patient->tags()->get()]);
    }

    public function detach(Request $request, Patient $patient, PatientTag $tag): JsonResponse
    {
        $this->authorize('update', $patient);

        $patient->tags()->detach($tag->id);

        return response()->json(['data' => $patient->tags()->get()]);
    }
}
