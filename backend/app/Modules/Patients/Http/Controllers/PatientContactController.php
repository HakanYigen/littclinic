<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Modules\Patients\Http\Requests\PatientContactStoreRequest;
use App\Modules\Patients\Http\Requests\PatientContactUpdateRequest;
use App\Modules\Patients\Http\Resources\PatientContactResource;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientContact;
use App\Modules\Patients\Services\PatientContactService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PatientContactController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly PatientContactService $contacts) {}

    public function index(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('view', $patient);

        return response()->json([
            'data' => PatientContactResource::collection(
                $patient->contacts()->orderByDesc('is_primary')->orderBy('id')->get()
            ),
        ]);
    }

    public function store(PatientContactStoreRequest $request, Patient $patient): JsonResponse
    {
        $this->authorize('manageContacts', $patient);

        $contact = $this->contacts->add($patient, $request->validated(), $request->user());

        return response()->json(['data' => new PatientContactResource($contact)], 201);
    }

    public function update(PatientContactUpdateRequest $request, Patient $patient, PatientContact $contact): JsonResponse
    {
        $this->authorize('manageContacts', $patient);

        abort_unless($contact->patient_id === $patient->id, 404);

        return response()->json([
            'data' => new PatientContactResource($this->contacts->update($contact, $request->validated(), $request->user())),
        ]);
    }

    public function makePrimary(Request $request, Patient $patient, PatientContact $contact): JsonResponse
    {
        $this->authorize('manageContacts', $patient);

        abort_unless($contact->patient_id === $patient->id, 404);

        return response()->json([
            'data' => new PatientContactResource($this->contacts->makePrimary($patient, $contact, $request->user())),
        ]);
    }

    public function deactivate(Request $request, Patient $patient, PatientContact $contact): JsonResponse
    {
        $this->authorize('manageContacts', $patient);

        abort_unless($contact->patient_id === $patient->id, 404);

        return response()->json([
            'data' => new PatientContactResource($this->contacts->deactivate($contact, $request->user())),
        ]);
    }
}
