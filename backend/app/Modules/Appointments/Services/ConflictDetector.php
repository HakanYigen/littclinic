<?php

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Enums\AppointmentStatus;
use App\Modules\Appointments\Enums\ConflictResourceType;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\TransportAssignment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Kaynak bazlı çakışma tespiti.
 * Kural (D-009): scheduled/confirmed/completed randevular uygunluğu bloke eder;
 * cancelled/no_show etmez. Çakışma = aralık kesişimi (başlangıç+bitiş).
 */
class ConflictDetector
{
    /**
     * Verilen personellerin yeni aralıkla çakışan AKTİF randevularını döner.
     *
     * @param  array<int, int>  $employeeIds
     * @return Collection<int, ConflictDetails>
     */
    public function employeeConflicts(
        array $employeeIds,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?int $excludeAppointmentId = null,
    ): Collection {
        if ($employeeIds === []) {
            return collect();
        }

        $appointments = Appointment::query()
            ->whereIn('status', $this->blockingStatuses())
            ->where('start_at', '<', $end)
            ->where('end_at', '>', $start)
            ->when($excludeAppointmentId !== null, fn ($q) => $q->where('id', '!=', $excludeAppointmentId))
            ->whereHas('employees', fn ($q) => $q->whereIn('employees.id', $employeeIds))
            ->with(['patient:id,first_name,last_name', 'employees:id,user_id'])
            ->get();

        return $appointments->flatMap(function (Appointment $appointment) use ($employeeIds, $start, $end): Collection {
            return collect($employeeIds)
                ->filter(fn (int $id) => $appointment->employees->contains('id', $id))
                ->map(fn (int $id) => new ConflictDetails(
                    ConflictResourceType::Employee,
                    $id,
                    $appointment->employees->firstWhere('id', $id)?->display_name ?? '#'.$id,
                    $appointment,
                    $start->max($appointment->start_at),
                    $end->min($appointment->end_at),
                ));
        });
    }

    /**
     * Sürücü çakışması: yeni görevin meşguliyet aralıkları, sürücünün mevcut
     * planlı görevleriyle kesişiyor mu?
     *
     * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $newIntervals
     * @return Collection<int, ConflictDetails>
     */
    public function driverConflicts(int $driverId, array $newIntervals, ?int $excludeAssignmentId = null): Collection
    {
        return $this->transportConflicts('driver', $driverId, $newIntervals, $excludeAssignmentId);
    }

    /**
     * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $newIntervals
     * @return Collection<int, ConflictDetails>
     */
    public function vehicleConflicts(int $vehicleId, array $newIntervals, ?int $excludeAssignmentId = null): Collection
    {
        return $this->transportConflicts('vehicle', $vehicleId, $newIntervals, $excludeAssignmentId);
    }

    /**
     * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $newIntervals
     * @return Collection<int, ConflictDetails>
     */
    private function transportConflicts(
        string $column,
        int $resourceId,
        array $newIntervals,
        ?int $excludeAssignmentId,
    ): Collection {
        $assignments = TransportAssignment::query()
            ->where($column.'_id', $resourceId)
            ->whereIn('status', [TransportAssignment::STATUS_PLANNED, TransportAssignment::STATUS_IN_PROGRESS])
            ->when($excludeAssignmentId !== null, fn ($q) => $q->where('id', '!=', $excludeAssignmentId))
            ->whereHas('appointment', fn ($q) => $q->whereIn('status', $this->blockingStatuses()))
            ->with(['appointment.patient:id,first_name,last_name', $column])
            ->get();

        $conflicts = collect();

        foreach ($assignments as $assignment) {
            $existingIntervals = TransportPlanner::occupiedIntervals($assignment);

            foreach ($newIntervals as $newInterval) {
                foreach ($existingIntervals as $existingInterval) {
                    if (! TransportPlanner::overlaps($existingInterval, $newInterval)) {
                        continue;
                    }

                    $resourceType = $column === 'driver'
                        ? ConflictResourceType::Driver
                        : ConflictResourceType::Vehicle;

                    $conflicts->push(new ConflictDetails(
                        $resourceType,
                        $resourceId,
                        $column === 'driver' ? $assignment->driver->name : $assignment->vehicle->plate,
                        $assignment->appointment,
                        $existingInterval[0]->max($newInterval[0]),
                        $existingInterval[1]->min($newInterval[1]),
                    ));

                    break 2; // görev başına tek çakışma kaydı yeterli
                }
            }
        }

        return $conflicts;
    }

    /**
     * @return array<int, string>
     */
    private function blockingStatuses(): array
    {
        return collect(AppointmentStatus::cases())
            ->filter(fn (AppointmentStatus $status) => $status->blocksAvailability())
            ->map(fn (AppointmentStatus $status) => $status->value)
            ->all();
    }
}
