<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Modules\Patients\Http\Requests\PatientDocumentStoreRequest;
use App\Modules\Patients\Http\Resources\PatientDocumentResource;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientDocument;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientDocumentController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('view', $patient);

        return response()->json([
            'data' => PatientDocumentResource::collection(
                $patient->documents()->with('uploader')->orderByDesc('created_at')->get()
            ),
        ]);
    }

    public function store(PatientDocumentStoreRequest $request, Patient $patient): JsonResponse
    {
        $this->authorize('manageDocuments', $patient);

        $file = $request->file('file');

        // Hasta belgeleri PRIVATE storage'da tutulur; public URL yoktur.
        $path = $file->store('patients/'.$patient->id, 'local');

        $document = $patient->documents()->create([
            'name' => $request->string('name', $file->getClientOriginalName())->toString(),
            'disk' => 'local',
            'path' => $path,
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        return response()->json(['data' => new PatientDocumentResource($document)], 201);
    }

    public function download(Request $request, Patient $patient, PatientDocument $document): StreamedResponse
    {
        $this->authorize('manageDocuments', $patient);

        abort_unless($document->patient_id === $patient->id, 404);

        return Storage::disk($document->disk)->download($document->path, $document->name);
    }
}
