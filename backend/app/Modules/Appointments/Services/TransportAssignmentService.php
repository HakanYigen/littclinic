<?php

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Enums\WaitPolicy;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\TransportAssignment;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Users\Models\User;
use App\Shared\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Ulaşım görevi (sürücü + araç) planlama ve durum yönetimi.
 * Çakışma kontrolü AppointmentService üzerinden lock altında yapılır;
 * bu servis planın kalıcı kaydını ve tarihçesini yönetir.
 */
class TransportAssignmentService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * @param  array<string, mixed>  $plan
     */
    public function createFromPlan(Appointment $appointment, array $plan, User $actor): TransportAssignment
    {
        $assignment = $appointment->transportAssignment()->create($this->attributes($appointment, $plan));

        $assignment->history()->create([
            'event' => 'created',
            'changed_by' => $actor->id,
            'metadata' => [
                'driver_id' => $assignment->driver_id,
                'vehicle_id' => $assignment->vehicle_id,
                'pickup_at' => $assignment->pickup_at?->toIso8601String(),
                'wait_policy' => $assignment->wait_policy->value,
                'return_required' => $assignment->return_required,
            ],
        ]);

        return $assignment;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    public function updateFromPlan(TransportAssignment $assignment, array $plan, User $actor): TransportAssignment
    {
        $before = [
            'driver_id' => $assignment->driver_id,
            'vehicle_id' => $assignment->vehicle_id,
            'pickup_at' => $assignment->pickup_at?->toIso8601String(),
            'wait_policy' => $assignment->wait_policy->value,
        ];

        $assignment->forceFill($this->attributes($assignment->appointment, $plan))->save();

        $assignment->history()->create([
            'event' => 'updated',
            'changed_by' => $actor->id,
            'metadata' => [
                'before' => $before,
                'after' => [
                    'driver_id' => $assignment->driver_id,
                    'vehicle_id' => $assignment->vehicle_id,
                    'pickup_at' => $assignment->pickup_at?->toIso8601String(),
                    'wait_policy' => $assignment->wait_policy->value,
                ],
            ],
        ]);

        return $assignment->fresh();
    }

    /**
     * Randevu oluşturulduktan sonra eksik ulaşım planını tamamlar.
     * Çakışma kontrolü yapar (lock altında).
     *
     * @param  array<string, mixed>  $plan
     */
    public function plan(Appointment $appointment, array $plan, User $actor): TransportAssignment
    {
        $service = app(AppointmentService::class);
        $detector = app(ConflictDetector::class);
        $locker = app(ResourceLocker::class);

        $travelMinutes = (int) ($plan['travel_minutes'] ?? Setting::get('transport.default_travel_minutes', 30));
        $pickupAt = isset($plan['pickup_at'])
            ? CarbonImmutable::parse($plan['pickup_at'])->utc()
            : $appointment->start_at->subMinutes($travelMinutes);
        $waitPolicy = WaitPolicy::tryFrom($plan['wait_policy'] ?? 'drop_off') ?? WaitPolicy::DropOff;
        $returnRequired = (bool) ($plan['return_required'] ?? false);

        $intervals = TransportPlanner::intervalsFor(
            $pickupAt,
            $travelMinutes,
            $appointment->start_at,
            $appointment->end_at,
            $waitPolicy,
            $returnRequired,
            isset($plan['return_minutes']) ? (int) $plan['return_minutes'] : null,
            (int) Setting::get('transport.buffer_minutes', 10),
        );

        $dates = collect([$pickupAt->toDateString(), $appointment->end_at->toDateString()])->unique();
        $resources = [];

        foreach ($dates as $date) {
            $resources[] = ['driver', (int) $plan['driver_id'], $date];
            $resources[] = ['vehicle', (int) $plan['vehicle_id'], $date];
        }

        return $locker->withLock($resources, function () use (
            $appointment, $plan, $actor, $detector, $intervals,
        ): TransportAssignment {
            $conflicts = $detector->driverConflicts((int) $plan['driver_id'], $intervals)
                ->merge($detector->vehicleConflicts((int) $plan['vehicle_id'], $intervals));

            $override = (bool) ($plan['override'] ?? false);

            if ($conflicts->isNotEmpty() && ! $override) {
                throw new SchedulingConflictException($conflicts->map->toArray()->all());
            }

            if ($conflicts->isNotEmpty() && $override) {
                if (! $actor->hasPermission('appointments.scheduling.override')) {
                    abort(403, 'Çakışma istisnası verme yetkiniz yok.');
                }

                if (trim((string) ($plan['override_reason'] ?? '')) === '') {
                    throw ValidationException::withMessages([
                        'override_reason' => ['Çakışma istisnası onayında gerekçe zorunludur.'],
                    ]);
                }

                $this->audit->record('transport.conflict_override', $appointment, [
                    'conflict_count' => $conflicts->count(),
                    'reason' => $plan['override_reason'],
                ], actor: $actor);
            }

            $appointment->forceFill(['transport_required' => true])->save();

            $existing = $appointment->transportAssignment;

            $assignment = $existing
                ? $this->updateFromPlan($existing, $plan, $actor)
                : $this->createFromPlan($appointment, $plan, $actor);

            $this->audit->record('transport.plan', $appointment, [
                'assignment_id' => $assignment->id,
            ], actor: $actor);

            return $assignment;
        });
    }

    public function markInProgress(TransportAssignment $assignment, User $actor): TransportAssignment
    {
        return $this->transition($assignment, TransportAssignment::STATUS_IN_PROGRESS, 'in_progress', $actor);
    }

    public function complete(TransportAssignment $assignment, User $actor): TransportAssignment
    {
        return $this->transition($assignment, TransportAssignment::STATUS_COMPLETED, 'completed', $actor);
    }

    public function cancel(TransportAssignment $assignment, User $actor): TransportAssignment
    {
        return $this->transition($assignment, TransportAssignment::STATUS_CANCELLED, 'cancelled', $actor);
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function attributes(Appointment $appointment, array $plan): array
    {
        $travelMinutes = (int) ($plan['travel_minutes'] ?? Setting::get('transport.default_travel_minutes', 30));

        return [
            'driver_id' => $plan['driver_id'] ?? null,
            'vehicle_id' => $plan['vehicle_id'] ?? null,
            'pickup_at' => isset($plan['pickup_at'])
                ? CarbonImmutable::parse($plan['pickup_at'])->utc()
                : $appointment->start_at->subMinutes($travelMinutes),
            'travel_minutes' => $travelMinutes,
            'wait_policy' => WaitPolicy::tryFrom($plan['wait_policy'] ?? 'drop_off') ?? WaitPolicy::DropOff,
            'return_required' => (bool) ($plan['return_required'] ?? false),
            'return_minutes' => isset($plan['return_minutes']) ? (int) $plan['return_minutes'] : null,
            'pickup_point' => $plan['pickup_point'] ?? null,
            'dropoff_point' => $plan['dropoff_point'] ?? null,
            'note' => $plan['note'] ?? null,
            'status' => TransportAssignment::STATUS_PLANNED,
        ];
    }

    private function transition(
        TransportAssignment $assignment,
        string $status,
        string $event,
        User $actor,
    ): TransportAssignment {
        $assignment->forceFill(['status' => $status])->save();

        $assignment->history()->create([
            'event' => $event,
            'changed_by' => $actor->id,
        ]);

        $this->audit->record('transport.'.$event, $assignment->appointment, [
            'assignment_id' => $assignment->id,
        ], actor: $actor);

        return $assignment->fresh();
    }
}
