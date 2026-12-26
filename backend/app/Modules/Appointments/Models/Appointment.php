<?php

namespace App\Modules\Appointments\Models;

use App\Modules\Appointments\Enums\AppointmentStatus;
use App\Modules\Appointments\Enums\LocationType;
use App\Modules\Patients\Models\Patient;
use App\Modules\Services\Models\Service;
use App\Modules\Users\Models\Branch;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Appointment extends Model
{
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'branch_id',
        'series_id',
        'start_at',
        'end_at',
        'status',
        'location_type',
        'transport_required',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'status' => AppointmentStatus::class,
            'location_type' => LocationType::class,
            'transport_required' => 'boolean',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(AppointmentSeries::class, 'series_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'appointment_services');
    }

    public function employees(): BelongsToMany
    {
        // Silinmiş (eski) personel de geçmiş randevularda görünmeye devam eder.
        return $this->belongsToMany(Employee::class, 'appointment_employees')->withTrashed();
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(AppointmentStatusHistory::class)->orderBy('created_at');
    }

    public function cancellations(): HasMany
    {
        return $this->hasMany(AppointmentCancellation::class)->orderByDesc('cancelled_at');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(AppointmentReminder::class);
    }

    public function transportAssignment(): HasOne
    {
        return $this->hasOne(TransportAssignment::class);
    }

    public function latestCancellation(): ?AppointmentCancellation
    {
        return $this->cancellations()->first();
    }

    public function isActive(): bool
    {
        return $this->status->blocksAvailability() && $this->status !== AppointmentStatus::Completed;
    }
}
