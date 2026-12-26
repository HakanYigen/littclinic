<?php

namespace App\Modules\Appointments\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConflictOverride extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'appointment_id',
        'resource_type',
        'resource_id',
        'reason',
        'overridden_by',
    ];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function overriddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'overridden_by');
    }
}
