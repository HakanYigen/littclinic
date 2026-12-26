<?php

namespace App\Modules\Appointments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'patient' => [
                'id' => $this->patient_id,
                'full_name' => $this->whenLoaded('patient', fn () => $this->patient->full_name),
                'phone_primary' => $this->whenLoaded('patient', fn () => $this->patient->phone_primary),
            ],
            'status' => [
                'value' => $this->status->value,
                'label' => $this->status->label(),
            ],
            'location_type' => [
                'value' => $this->location_type->value,
                'label' => $this->location_type->label(),
            ],
            'transport_required' => $this->transport_required,
            'start_at' => $this->start_at?->toIso8601String(),
            'end_at' => $this->end_at?->toIso8601String(),
            'notes' => $this->notes,
            'series_id' => $this->series_id,
            'services' => $this->whenLoaded('services', fn () => $this->services->map(fn ($service) => [
                'id' => $service->id,
                'code' => $service->code,
                'name' => $service->name,
                'duration_minutes' => $service->duration_minutes,
            ])),
            'employees' => $this->whenLoaded('employees', fn () => $this->employees->map(fn ($employee) => [
                'id' => $employee->id,
                'name' => $employee->display_name,
                'color' => $employee->user?->display_color,
            ])),
            'transport_assignment' => $this->whenLoaded('transportAssignment', function () {
                if (! $this->transportAssignment) {
                    return null;
                }

                return [
                    'id' => $this->transportAssignment->id,
                    'driver' => $this->transportAssignment->driver ? [
                        'id' => $this->transportAssignment->driver->id,
                        'name' => $this->transportAssignment->driver->name,
                    ] : null,
                    'vehicle' => $this->transportAssignment->vehicle ? [
                        'id' => $this->transportAssignment->vehicle->id,
                        'plate' => $this->transportAssignment->vehicle->plate,
                    ] : null,
                    'pickup_at' => $this->transportAssignment->pickup_at?->toIso8601String(),
                    'travel_minutes' => $this->transportAssignment->travel_minutes,
                    'wait_policy' => $this->transportAssignment->wait_policy->value,
                    'wait_policy_label' => $this->transportAssignment->wait_policy->label(),
                    'return_required' => $this->transportAssignment->return_required,
                    'return_minutes' => $this->transportAssignment->return_minutes,
                    'pickup_point' => $this->transportAssignment->pickup_point,
                    'dropoff_point' => $this->transportAssignment->dropoff_point,
                    'note' => $this->transportAssignment->note,
                    'status' => $this->transportAssignment->status,
                ];
            }),
            'cancellation' => $this->whenLoaded('cancellations', function () {
                $latest = $this->latestCancellation();

                if (! $latest) {
                    return null;
                }

                return [
                    'cancelled_at' => $latest->cancelled_at?->toIso8601String(),
                    'cancelled_by' => $latest->cancelledBy?->name,
                    'reason' => $latest->reason,
                    'notes' => $latest->notes,
                ];
            }),
            'reminders' => $this->whenLoaded('reminders', fn () => $this->reminders->map(fn ($reminder) => [
                'id' => $reminder->id,
                'channel' => $reminder->channel,
                'send_at' => $reminder->send_at?->toIso8601String(),
                'status' => $reminder->status,
                'sent_at' => $reminder->sent_at?->toIso8601String(),
                'error' => $reminder->error,
            ])),
            'can' => [
                'update' => $user?->hasPermission('appointments.update') ?? false,
                'cancel' => $user?->hasPermission('appointments.cancel') ?? false,
                'delete' => $user?->hasPermission('appointments.delete') ?? false,
                'reactivate' => $user?->hasPermission('appointments.reactivate') ?? false,
                'complete' => $user?->hasPermission('appointments.complete') ?? false,
                'override' => $user?->hasPermission('appointments.scheduling.override') ?? false,
            ],
        ];
    }
}
