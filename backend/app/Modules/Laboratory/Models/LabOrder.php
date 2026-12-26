<?php

namespace App\Modules\Laboratory\Models;

use App\Modules\Laboratory\Enums\LabOrderStatus;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'appointment_id',
        'order_no',
        'status',
        'ordered_at',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => LabOrderStatus::class,
            'ordered_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LabOrderItem::class);
    }

    public function specimens(): HasMany
    {
        return $this->hasMany(LabSpecimen::class);
    }
}
