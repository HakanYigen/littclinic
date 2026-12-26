<?php

namespace App\Modules\Appointments\Models;

use App\Modules\Appointments\Enums\ConflictResourceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchedulingConflict extends Model
{
    protected $fillable = [
        'resource_type',
        'resource_id',
        'existing_appointment_id',
        'proposed_appointment_id',
        'conflict_type',
        'starts_at',
        'ends_at',
        'resolved',
    ];

    protected function casts(): array
    {
        return [
            'resource_type' => ConflictResourceType::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'resolved' => 'boolean',
        ];
    }

    public function existingAppointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'existing_appointment_id');
    }

    public function proposedAppointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'proposed_appointment_id');
    }
}
