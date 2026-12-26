<?php

namespace App\Modules\Appointments\Http\Controllers;

use App\Modules\Appointments\Http\Requests\AppointmentCancelRequest;
use App\Modules\Appointments\Http\Requests\AppointmentReactivateRequest;
use App\Modules\Appointments\Http\Requests\AppointmentStoreRequest;
use App\Modules\Appointments\Http\Requests\AppointmentUpdateRequest;
use App\Modules\Appointments\Http\Requests\AvailabilityRequest;
use App\Modules\Appointments\Http\Requests\BulkAppointmentStoreRequest;
use App\Modules\Appointments\Http\Resources\AppointmentResource;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Appointments\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AppointmentController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly AvailabilityService $availability,
    ) {}

    /**
     * Gün (date=YYYY-MM-DD) veya aralık (start/end ISO) bazlı randevu listesi.
     * İptal edilenler de döner — takvimde üzeri çizili gösterim için.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('appointments.view');

        $query = Appointment::query()
            ->with(['patient:id,first_name,last_name,phone_primary', 'services', 'employees.user:id,name,display_color', 'transportAssignment.driver', 'transportAssignment.vehicle', 'cancellations.cancelledBy', 'reminders'])
            ->orderBy('start_at');

        if ($date = $request->query('date')) {
            $day = CarbonImmutable::parse($date, config('littclinic.timezone', 'Europe/Istanbul'));
            $query->whereBetween('start_at', [$day->startOfDay()->utc(), $day->endOfDay()->utc()]);
        } elseif ($request->query('start') && $request->query('end')) {
            $query->whereBetween('start_at', [
                CarbonImmutable::parse((string) $request->query('start'))->utc(),
                CarbonImmutable::parse((string) $request->query('end'))->utc(),
            ]);
        }

        if ($request->query('employee_id')) {
            $query->whereHas('employees', fn ($q) => $q->where('employees.id', (int) $request->query('employee_id')));
        }

        if ($request->query('patient_id')) {
            $query->where('patient_id', (int) $request->query('patient_id'));
        }

        if ($request->query('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        return AppointmentResource::collection($query->get()->sortBy('start_at')->values())
            ->response();
    }

    public function show(Request $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('appointments.view');

        return response()->json([
            'data' => new AppointmentResource(
                $appointment->load([
                    'patient:id,first_name,last_name,phone_primary',
                    'services',
                    'employees.user:id,name,display_color',
                    'transportAssignment.driver',
                    'transportAssignment.vehicle',
                    'cancellations.cancelledBy',
                    'reminders',
                ])
            ),
        ]);
    }

    public function store(AppointmentStoreRequest $request): JsonResponse
    {
        $this->authorize('appointments.create');

        $result = $this->appointments->create($request->validated(), $request->user());

        return response()->json([
            'data' => new AppointmentResource(
                $result['appointment']->load([
                    'patient:id,first_name,last_name,phone_primary', 'services', 'employees.user:id,name,display_color',
                    'transportAssignment.driver', 'transportAssignment.vehicle', 'cancellations.cancelledBy', 'reminders',
                ])
            ),
            'conflicts_recorded' => $result['conflicts_recorded'],
            'transport_warnings' => $result['transport_warnings'],
        ], 201);
    }

    public function bulkStore(BulkAppointmentStoreRequest $request): JsonResponse
    {
        $this->authorize('appointments.create');

        $result = $this->appointments->bulkCreate($request->validated(), $request->user());

        return response()->json([
            'data' => AppointmentResource::collection($result['appointments']),
            'conflicts_recorded' => $result['conflicts_recorded'],
            'transport_warnings' => $result['transport_warnings'],
        ], 201);
    }

    public function update(AppointmentUpdateRequest $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('appointments.update');

        $result = $this->appointments->update($appointment, $request->validated(), $request->user());

        return response()->json([
            'data' => new AppointmentResource(
                $result['appointment']->load([
                    'patient:id,first_name,last_name,phone_primary', 'services', 'employees.user:id,name,display_color',
                    'transportAssignment.driver', 'transportAssignment.vehicle', 'cancellations.cancelledBy', 'reminders',
                ])
            ),
            'conflicts_recorded' => $result['conflicts_recorded'],
            'transport_warnings' => $result['transport_warnings'],
        ]);
    }

    public function cancel(AppointmentCancelRequest $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('appointments.cancel');

        $appointment = $this->appointments->cancel(
            $appointment,
            $request->string('reason')->toString() ?: null,
            $request->string('notes')->toString() ?: null,
            $request->user(),
        );

        return response()->json([
            'data' => new AppointmentResource($appointment->load('cancellations.cancelledBy')),
        ]);
    }

    public function destroy(Request $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('appointments.delete');

        $this->appointments->deleteCancelled($appointment, $request->user());

        return response()->json(['message' => 'Randevu silindi.']);
    }

    public function reactivate(AppointmentReactivateRequest $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('appointments.reactivate');

        return response()->json([
            'data' => new AppointmentResource($this->appointments->reactivate($appointment, $request->validated(), $request->user())),
        ]);
    }

    public function confirm(Request $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('appointments.update');

        return response()->json(['data' => new AppointmentResource($this->appointments->confirm($appointment, $request->user()))]);
    }

    public function complete(Request $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('appointments.complete');

        return response()->json(['data' => new AppointmentResource($this->appointments->complete($appointment, $request->user()))]);
    }

    public function noShow(Request $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('appointments.complete');

        return response()->json(['data' => new AppointmentResource($this->appointments->markNoShow($appointment, $request->user()))]);
    }

    /**
     * Alternatif saat önerileri (çakışma uyarısı içinde de döner; bu endpoint
     * form açıkken "uygun saatler" önizlemesi içindir).
     */
    public function availability(AvailabilityRequest $request): JsonResponse
    {
        $this->authorize('appointments.view');

        return response()->json([
            'data' => $this->availability->suggest(
                CarbonImmutable::parse($request->string('date')->toString(), config('littclinic.timezone', 'Europe/Istanbul')),
                (int) $request->integer('duration_minutes'),
                array_map('intval', $request->input('employee_ids', [])),
                (int) $request->integer('limit', 5),
            ),
        ]);
    }
}
