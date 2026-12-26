<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeAttendance extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CORRECTED = 'corrected';

    protected $table = 'employee_attendance';

    protected $fillable = [
        'employee_id',
        'employee_shift_id',
        'clock_in_at',
        'clock_out_at',
        'clock_in_by',
        'clock_out_by',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(EmployeeShift::class, 'employee_shift_id');
    }

    public function clockInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'clock_in_by');
    }

    public function clockOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'clock_out_by');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class, 'attendance_id');
    }

    public function isOpen(): bool
    {
        return $this->clock_out_at === null;
    }

    public function workedMinutes(): ?int
    {
        if ($this->clock_out_at === null) {
            return null;
        }

        return (int) $this->clock_in_at->diffInMinutes($this->clock_out_at);
    }
}
