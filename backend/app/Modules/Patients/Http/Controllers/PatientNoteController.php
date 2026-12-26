<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Modules\Patients\Http\Requests\PatientNoteStoreRequest;
use App\Modules\Patients\Http\Resources\PatientNoteResource;
use App\Modules\Patients\Models\Patient;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PatientNoteController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('view', $patient);

        $query = $patient->notes()->with('author')->orderByDesc('created_at');

        // Hassas notlar yalnızca patients.notes.manage yetkililerine görünür.
        if (! $request->user()->can('manageSensitiveNotes', $patient)) {
            $query->where('is_sensitive', false);
        }

        return response()->json([
            'data' => PatientNoteResource::collection($query->get()),
        ]);
    }

    public function store(PatientNoteStoreRequest $request, Patient $patient): JsonResponse
    {
        $isSensitive = (bool) $request->boolean('is_sensitive');

        if ($isSensitive) {
            $this->authorize('manageSensitiveNotes', $patient);
        } else {
            $this->authorize('update', $patient);
        }

        $note = $patient->notes()->create([
            'author_id' => $request->user()->id,
            'is_sensitive' => $isSensitive,
            'content' => $request->string('content')->toString(),
        ]);

        return response()->json(['data' => new PatientNoteResource($note->load('author'))], 201);
    }
}
