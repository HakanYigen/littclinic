<?php

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Enums\ConflictResourceType;
use App\Modules\Appointments\Models\Appointment;
use Carbon\CarbonImmutable;

/**
 * Çakışma uyarı ekranında gösterilen tek bir çakışma kaydı.
 */
class ConflictDetails
{
    public function __construct(
        public readonly ConflictResourceType $resourceType,
        public readonly int $resourceId,
        public readonly string $resourceName,
        public readonly ?Appointment $existingAppointment,
        public readonly CarbonImmutable $overlapStart,
        public readonly CarbonImmutable $overlapEnd,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'resource_type' => $this->resourceType->value,
            'resource_label' => $this->resourceType->label(),
            'resource_id' => $this->resourceId,
            'resource_name' => $this->resourceName,
            'existing_appointment' => $this->existingAppointment ? [
                'id' => $this->existingAppointment->id,
                'patient_name' => $this->existingAppointment->patient?->full_name,
                'starts_at' => $this->existingAppointment->start_at?->toIso8601String(),
                'ends_at' => $this->existingAppointment->end_at?->toIso8601String(),
                'status' => $this->existingAppointment->status?->value,
            ] : null,
            'overlap' => [
                'starts_at' => $this->overlapStart->toIso8601String(),
                'ends_at' => $this->overlapEnd->toIso8601String(),
            ],
            'type' => 'overlap',
        ];
    }
}
