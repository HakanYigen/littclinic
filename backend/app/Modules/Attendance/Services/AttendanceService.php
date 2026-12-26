<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceApproval;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\Models\EmployeeAttendance;
use App\Modules\Attendance\Models\EmployeeLeave;
use App\Modules\Attendance\Models\EmployeeShift;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puantaj kuralları:
 * - Giriş/çıkış SUNUCU zaman damgasıyla kaydedilir; personel kendi kaydını yapar.
 * - Açık kayıt varken ikinci giriş ENGELLENİR (personel satırı kilitlenir).
 * - Çıkış kaydı olmadan kayıt tamamlanmış sayılmaz.
 * - Yönetici düzeltmesi ESKİ KAYDI YOK ETMEZ: düzeltme talebi + onay + audit.
 * - GPS/biyometri verisi TOPLANMAZ.
 */
class AttendanceService
{
    public function __construct(private readonly AuditService $audit) {}

    public function clockIn(Employee $employee, User $actor): EmployeeAttendance
    {
        if (! $employee->is_active) {
            throw ValidationException::withMessages(['employee' => ['Pasif personel giriş yapamaz.']]);
        }

        $attendance = DB::transaction(function () use ($employee, $actor): EmployeeAttendance {
            // Aynı personel için eşzamanlı girişleri serileştir
            Employee::query()->whereKey($employee->id)->lockForUpdate()->first();

            $open = EmployeeAttendance::query()
                ->where('employee_id', $employee->id)
                ->whereNull('clock_out_at')
                ->first();

            if ($open) {
                throw ValidationException::withMessages([
                    'attendance' => ['Açık vardiya kaydınız var; önce çıkış yapmalısınız.'],
                ]);
            }

            $now = CarbonImmutable::now();

            $shift = EmployeeShift::query()
                ->where('employee_id', $employee->id)
                ->where('is_active', true)
                ->where('starts_at', '<=', $now)
                ->where('ends_at', '>=', $now)
                ->orderBy('starts_at')
                ->first();

            $attendance = EmployeeAttendance::query()->create([
                'employee_id' => $employee->id,
                'employee_shift_id' => $shift?->id,
                'clock_in_at' => $now,
                'clock_in_by' => $actor->id,
                'status' => EmployeeAttendance::STATUS_OPEN,
            ]);

            $this->audit->record('attendance.clock_in', $attendance, [
                'employee_id' => $employee->id,
                'shift_id' => $shift?->id,
            ], actor: $actor);

            return $attendance;
        });

        return $attendance->fresh();
    }

    public function clockOut(Employee $employee, User $actor): EmployeeAttendance
    {
        $attendance = DB::transaction(function () use ($employee, $actor): EmployeeAttendance {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->first();

            $open = EmployeeAttendance::query()
                ->where('employee_id', $employee->id)
                ->whereNull('clock_out_at')
                ->lockForUpdate()
                ->first();

            if (! $open) {
                throw ValidationException::withMessages([
                    'attendance' => ['Açık vardiya kaydı yok; önce giriş yapmalısınız.'],
                ]);
            }

            $open->forceFill([
                'clock_out_at' => CarbonImmutable::now(),
                'clock_out_by' => $actor->id,
                'status' => EmployeeAttendance::STATUS_COMPLETED,
            ])->save();

            $this->audit->record('attendance.clock_out', $open, [
                'employee_id' => $employee->id,
                'worked_minutes' => $open->workedMinutes(),
            ], actor: $actor);

            return $open;
        });

        return $attendance->fresh();
    }

    /**
     * Personelin bugünü: vardiya, açık kayıt ve son kayıtlar.
     *
     * @return array<string, mixed>
     */
    public function today(Employee $employee): array
    {
        $timezone = config('littclinic.timezone', 'Europe/Istanbul');
        $now = CarbonImmutable::now($timezone);
        $start = $now->startOfDay()->utc();
        $end = $now->endOfDay()->utc();

        $open = EmployeeAttendance::query()
            ->where('employee_id', $employee->id)
            ->whereNull('clock_out_at')
            ->first();

        $todayRecords = EmployeeAttendance::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('clock_in_at', [$start, $end])
            ->orderByDesc('clock_in_at')
            ->get();

        $shifts = EmployeeShift::query()
            ->where('employee_id', $employee->id)
            ->where('is_active', true)
            ->whereBetween('starts_at', [$start, $end])
            ->orderBy('starts_at')
            ->get();

        $recent = EmployeeAttendance::query()
            ->where('employee_id', $employee->id)
            ->orderByDesc('clock_in_at')
            ->limit(10)
            ->get();

        $leave = EmployeeLeave::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->whereDate('starts_on', '<=', $now->toDateString())
            ->whereDate('ends_on', '>=', $now->toDateString())
            ->first();

        return [
            'employee' => ['id' => $employee->id, 'name' => $employee->display_name],
            'now' => CarbonImmutable::now()->toIso8601String(),
            'open_attendance' => $open ? $this->payload($open) : null,
            'today_records' => $todayRecords->map(fn ($record) => $this->payload($record)),
            'today_shifts' => $shifts->map(fn (EmployeeShift $shift) => [
                'id' => $shift->id,
                'starts_at' => $shift->starts_at?->toIso8601String(),
                'ends_at' => $shift->ends_at?->toIso8601String(),
                'note' => $shift->note,
            ]),
            'recent_records' => $recent->map(fn ($record) => $this->payload($record)),
            'active_leave' => $leave ? [
                'id' => $leave->id,
                'type' => $leave->type,
                'starts_on' => $leave->starts_on?->toDateString(),
                'ends_on' => $leave->ends_on?->toDateString(),
            ] : null,
        ];
    }

    /**
     * Düzeltme TALEBİ: kayıt değiştirilmez; onay sonrası uygulanır.
     *
     * @param  array<string, mixed>  $data
     */
    public function requestCorrection(EmployeeAttendance $attendance, array $data, User $actor): AttendanceCorrection
    {
        $before = [
            'clock_in_at' => $attendance->clock_in_at?->toIso8601String(),
            'clock_out_at' => $attendance->clock_out_at?->toIso8601String(),
        ];

        $after = [
            'clock_in_at' => isset($data['clock_in_at'])
                ? CarbonImmutable::parse($data['clock_in_at'])->utc()->toIso8601String()
                : $before['clock_in_at'],
            'clock_out_at' => array_key_exists('clock_out_at', $data)
                ? ($data['clock_out_at'] ? CarbonImmutable::parse($data['clock_out_at'])->utc()->toIso8601String() : null)
                : $before['clock_out_at'],
        ];

        if ($after['clock_in_at'] === $before['clock_in_at'] && $after['clock_out_at'] === $before['clock_out_at']) {
            throw ValidationException::withMessages(['correction' => ['En az bir alan değişmeli.']]);
        }

        if ($after['clock_out_at'] !== null && CarbonImmutable::parse($after['clock_out_at'])->lte(CarbonImmutable::parse($after['clock_in_at']))) {
            throw ValidationException::withMessages(['clock_out_at' => ['Çıkış saati girişten sonra olmalı.']]);
        }

        $correction = AttendanceCorrection::query()->create([
            'attendance_id' => $attendance->id,
            'requested_by' => $actor->id,
            'reason' => $data['reason'],
            'before' => $before,
            'after' => $after,
            'status' => AttendanceCorrection::STATUS_PENDING,
        ]);

        $this->audit->record('attendance.correction.request', $attendance, [
            'correction_id' => $correction->id,
            'reason' => $data['reason'],
        ], actor: $actor);

        return $correction->fresh();
    }

    /**
     * Düzeltmeyi onayla/reddet. Onayda yeni değerler uygulanır; eski değerler
     * correction.before + audit kaydında korunur.
     */
    public function decideCorrection(AttendanceCorrection $correction, string $decision, ?string $notes, User $actor): AttendanceCorrection
    {
        if ($correction->status !== AttendanceCorrection::STATUS_PENDING) {
            throw ValidationException::withMessages(['correction' => ['Bu düzeltme zaten karara bağlanmış.']]);
        }

        DB::transaction(function () use ($correction, $decision, $notes, $actor): void {
            $attendance = $correction->attendance;

            if ($decision === 'approved') {
                $attendance->forceFill([
                    'clock_in_at' => CarbonImmutable::parse($correction->after['clock_in_at'])->utc(),
                    'clock_out_at' => $correction->after['clock_out_at']
                        ? CarbonImmutable::parse($correction->after['clock_out_at'])->utc()
                        : null,
                    'status' => EmployeeAttendance::STATUS_CORRECTED,
                ])->save();
            }

            $correction->forceFill([
                'status' => $decision,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            AttendanceApproval::query()->create([
                'attendance_correction_id' => $correction->id,
                'approved_by' => $actor->id,
                'decision' => $decision,
                'notes' => $notes,
            ]);
        });

        $this->audit->record('attendance.correction.'.$decision, $correction->attendance, [
            'correction_id' => $correction->id,
            'notes' => $notes,
        ], actor: $actor);

        return $correction->fresh(['approval']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function monthlyReport(string $month, ?int $employeeId = null, ?User $viewer = null): array
    {
        $timezone = config('littclinic.timezone', 'Europe/Istanbul');
        $start = CarbonImmutable::parse($month.'-01', $timezone)->startOfMonth();
        $end = $start->endOfMonth();
        $showWage = (bool) $viewer?->hasRole('super_admin');

        $query = EmployeeAttendance::query()
            ->with(['employee.user:id,name'])
            ->whereBetween('clock_in_at', [$start->utc(), $end->utc()])
            ->orderBy('clock_in_at');

        if ($employeeId !== null) {
            $query->where('employee_id', $employeeId);
        }

        return $query->get()
            ->groupBy(fn (EmployeeAttendance $record) => $record->employee_id.'|'.$record->clock_in_at->setTimezone($timezone)->toDateString())
            ->map(function ($records) use ($timezone, $showWage) {
                /** @var EmployeeAttendance $first */
                $first = $records->first();
                $lastOut = $records->whereNotNull('clock_out_at')->sortByDesc('clock_out_at')->first()?->clock_out_at;
                $totalMinutes = $records->sum(fn (EmployeeAttendance $record) => $record->workedMinutes() ?? 0);

                $row = [
                    'employee_id' => $first->employee_id,
                    'employee_name' => $first->employee?->display_name,
                    'date' => $first->clock_in_at->setTimezone($timezone)->toDateString(),
                    'first_in' => $first->clock_in_at->setTimezone($timezone)->format('H:i'),
                    'last_out' => $lastOut?->setTimezone($timezone)->format('H:i'),
                    'total_minutes' => (int) $totalMinutes,
                    'total_hours' => number_format($totalMinutes / 60, 2, '.', ''),
                    'has_open' => $records->contains(fn (EmployeeAttendance $record) => $record->isOpen()),
                ];

                // Saatlik ücret ve ödenecek tutar yalnızca süper admin raporunda yer alır.
                if ($showWage) {
                    $rate = $first->employee?->hourly_rate;
                    $row['hourly_rate'] = $rate;
                    $row['payable'] = $this->payable($totalMinutes, $rate);
                }

                return $row;
            })
            ->values()
            ->all();
    }

    /**
     * Personel bazında aylık toplamlar (rapor özeti).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function summarizeMonthly(array $rows, ?User $viewer = null): array
    {
        $showWage = (bool) $viewer?->hasRole('super_admin');

        return collect($rows)
            ->groupBy('employee_id')
            ->map(function ($employeeRows) use ($showWage) {
                $first = $employeeRows->first();
                $totalMinutes = (int) $employeeRows->sum('total_minutes');

                $summary = [
                    'employee_id' => $first['employee_id'],
                    'employee_name' => $first['employee_name'],
                    'days' => $employeeRows->count(),
                    'total_minutes' => $totalMinutes,
                    'total_hours' => number_format($totalMinutes / 60, 2, '.', ''),
                ];

                if ($showWage) {
                    $rate = $first['hourly_rate'] ?? null;
                    $summary['hourly_rate'] = $rate;
                    $summary['payable'] = $this->payable($totalMinutes, $rate);
                }

                return $summary;
            })
            ->values()
            ->all();
    }

    /**
     * Personel bazlı aylık özet (günlük rapordan türetilir).
     *
     * @return array<int, array<string, mixed>>
     */
    public function monthlySummary(string $month, ?int $employeeId = null, ?User $viewer = null): array
    {
        return $this->summarizeMonthly($this->monthlyReport($month, $employeeId, $viewer), $viewer);
    }

    private function payable(int $totalMinutes, mixed $hourlyRate): ?string
    {
        if ($hourlyRate === null || $hourlyRate === '') {
            return null;
        }

        return number_format(round(($totalMinutes / 60) * (float) $hourlyRate, 2), 2, '.', '');
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(EmployeeAttendance $attendance): array
    {
        return [
            'id' => $attendance->id,
            'employee_id' => $attendance->employee_id,
            'clock_in_at' => $attendance->clock_in_at?->toIso8601String(),
            'clock_out_at' => $attendance->clock_out_at?->toIso8601String(),
            'status' => $attendance->status,
            'worked_minutes' => $attendance->workedMinutes(),
            'is_open' => $attendance->isOpen(),
        ];
    }
}
