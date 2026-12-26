<?php

namespace App\Modules\Appointments\Models;

use App\Modules\Appointments\Enums\WaitPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportAssignment extends Model
{
    public const STATUS_PLANNED = 'planned';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'appointment_id',
        'driver_id',
        'vehicle_id',
        'pickup_at',
        'travel_minutes',
        'wait_policy',
        'return_required',
        'return_minutes',
        'pickup_point',
        'dropoff_point',
        'note',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'pickup_at' => 'datetime',
            'travel_minutes' => 'integer',
            'wait_policy' => WaitPolicy::class,
            'return_required' => 'boolean',
            'return_minutes' => 'integer',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(TransportAssignmentHistory::class)->orderBy('created_at');
    }

    public function isScheduled(): bool
    {
        return in_array($this->status, [self::STATUS_PLANNED, self::STATUS_IN_PROGRESS], true);
    }
}
