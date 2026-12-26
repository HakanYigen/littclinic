<?php

namespace App\Modules\Appointments\Http\Controllers;

use App\Modules\Appointments\Http\Requests\DriverStoreRequest;
use App\Modules\Appointments\Http\Requests\TransportPlanRequest;
use App\Modules\Appointments\Http\Requests\VehicleStoreRequest;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\Driver;
use App\Modules\Appointments\Models\TransportAssignment;
use App\Modules\Appointments\Models\Vehicle;
use App\Modules\Appointments\Services\TransportAssignmentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class TransportController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly TransportAssignmentService $assignments) {}

    /*
    |---------------------------------------------------------------
    | Sürücüler ve araçlar (yönetim paneli)
    |---------------------------------------------------------------
    */

    public function drivers(Request $request): JsonResponse
    {
        $this->authorize('transport.calendar.view');

        $query = Driver::query()->orderBy('name');

        if ($request->query('active') !== null) {
            $query->where('is_active', (bool) $request->query('active'));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function storeDriver(DriverStoreRequest $request): JsonResponse
    {
        $this->authorize('transport.drivers.manage');

        return response()->json(['data' => Driver::query()->create($request->validated())], 201);
    }

    public function updateDriver(DriverStoreRequest $request, Driver $driver): JsonResponse
    {
        $this->authorize('transport.drivers.manage');

        $driver->update($request->validated());

        return response()->json(['data' => $driver->fresh()]);
    }

    public function vehicles(Request $request): JsonResponse
    {
        $this->authorize('transport.calendar.view');

        $query = Vehicle::query()->orderBy('plate');

        if ($request->query('active') !== null) {
            $query->where('is_active', (bool) $request->query('active'));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function storeVehicle(VehicleStoreRequest $request): JsonResponse
    {
        $this->authorize('transport.vehicles.manage');

        return response()->json(['data' => Vehicle::query()->create($request->validated())], 201);
    }

    public function updateVehicle(VehicleStoreRequest $request, Vehicle $vehicle): JsonResponse
    {
        $this->authorize('transport.vehicles.manage');

        $vehicle->update($request->validated());

        return response()->json(['data' => $vehicle->fresh()]);
    }

    /*
    |---------------------------------------------------------------
    | Ulaşım görevleri (sürücü takvimi)
    |---------------------------------------------------------------
    */

    public function assignments(Request $request): JsonResponse
    {
        $this->authorize('transport.calendar.view');

        $query = TransportAssignment::query()
            ->with(['appointment.patient:id,first_name,last_name', 'appointment.employees.user:id,name,display_color', 'driver', 'vehicle'])
            ->orderBy('pickup_at');

        if ($driverId = $request->query('driver_id')) {
            $query->where('driver_id', (int) $driverId);
        }

        if ($date = $request->query('date')) {
            $day = CarbonImmutable::parse($date, config('littclinic.timezone', 'Europe/Istanbul'));
            $query->whereBetween('pickup_at', [$day->startOfDay()->utc(), $day->endOfDay()->utc()]);
        }

        return response()->json([
            'data' => $query->get()->map(fn (TransportAssignment $assignment) => $this->assignmentPayload($assignment)),
        ]);
    }

    public function plan(TransportPlanRequest $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('transport.assignments.manage');

        $assignment = $this->assignments->plan($appointment, $request->validated(), $request->user());

        return response()->json(['data' => $this->assignmentPayload($assignment->fresh(['appointment.patient', 'driver', 'vehicle']))], 201);
    }

    public function complete(Request $request, TransportAssignment $assignment): JsonResponse
    {
        $this->authorize('transport.assignments.manage');

        return response()->json(['data' => $this->assignmentPayload($this->assignments->complete($assignment, $request->user()))]);
    }

    public function cancel(Request $request, TransportAssignment $assignment): JsonResponse
    {
        $this->authorize('transport.assignments.manage');

        return response()->json(['data' => $this->assignmentPayload($this->assignments->cancel($assignment, $request->user()))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function assignmentPayload(TransportAssignment $assignment): array
    {
        return [
            'id' => $assignment->id,
            'appointment' => [
                'id' => $assignment->appointment_id,
                'patient_name' => $assignment->appointment?->patient?->full_name,
                'starts_at' => $assignment->appointment?->start_at?->toIso8601String(),
                'ends_at' => $assignment->appointment?->end_at?->toIso8601String(),
                'employees' => $assignment->appointment?->employees?->map(fn ($employee) => $employee->display_name) ?? [],
            ],
            'driver' => $assignment->driver ? ['id' => $assignment->driver->id, 'name' => $assignment->driver->name] : null,
            'vehicle' => $assignment->vehicle ? ['id' => $assignment->vehicle->id, 'plate' => $assignment->vehicle->plate] : null,
            'pickup_at' => $assignment->pickup_at?->toIso8601String(),
            'travel_minutes' => $assignment->travel_minutes,
            'wait_policy' => $assignment->wait_policy->value,
            'wait_policy_label' => $assignment->wait_policy->label(),
            'return_required' => $assignment->return_required,
            'return_minutes' => $assignment->return_minutes,
            'pickup_point' => $assignment->pickup_point,
            'dropoff_point' => $assignment->dropoff_point,
            'note' => $assignment->note,
            'status' => $assignment->status,
        ];
    }
}
