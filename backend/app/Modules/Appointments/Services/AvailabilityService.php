<?php

namespace App\Modules\Appointments\Services;

use App\Modules\Users\Models\Employee;
use App\Shared\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Alternatif saat önerileri: çakışmasız uygun aralıkların listesi.
 * İlk sürümde optimizasyon algoritması YOKTUR; 7 günlük pencerede
 * ayarlanabilir adımla (varsayılan 15 dk) boş slotlar taranır.
 */
class AvailabilityService
{
    public function __construct(private readonly ConflictDetector $detector) {}

    /**
     * @param  array<int, int>  $employeeIds
     * @return array<int, array{starts_at: string, ends_at: string}>
     */
    public function suggest(
        CarbonImmutable $date,
        int $durationMinutes,
        array $employeeIds,
        int $limit = 5,
    ): array {
        if ($employeeIds === []) {
            return [];
        }

        $timezone = config('littclinic.timezone', 'Europe/Istanbul');
        $step = (int) Setting::get('scheduling.slot_step_minutes', 15);
        $businessStart = (string) Setting::get('scheduling.business_hours.start', '08:00');
        $businessEnd = (string) Setting::get('scheduling.business_hours.end', '18:00');

        $employees = Employee::query()->whereIn('id', $employeeIds)->get();
        $slots = [];

        for ($dayOffset = 0; $dayOffset < 7; $dayOffset++) {
            $day = $date->addDays($dayOffset);

            if (! $this->allEmployeesWorkOn($employees, $day)) {
                continue;
            }

            $cursor = $this->timeOn($day, $businessStart, $timezone);
            $dayEnd = $this->timeOn($day, $businessEnd, $timezone);

            while ($cursor->addMinutes($durationMinutes)->lte($dayEnd)) {
                $slotStart = $cursor;
                $slotEnd = $cursor->addMinutes($durationMinutes);

                if ($this->slotFitsEmployees($employees, $slotStart, $slotEnd, $timezone)
                    && $this->detector->employeeConflicts($employeeIds, $slotStart, $slotEnd)->isEmpty()) {
                    $slots[] = [
                        'starts_at' => $slotStart->toIso8601String(),
                        'ends_at' => $slotEnd->toIso8601String(),
                    ];

                    if (count($slots) >= $limit) {
                        return $slots;
                    }
                }

                $cursor = $cursor->addMinutes($step);
            }
        }

        return $slots;
    }

    /**
     * @param  Collection<int, Employee>  $employees
     */
    private function allEmployeesWorkOn($employees, CarbonImmutable $day): bool
    {
        $dayOfWeek = $day->dayOfWeekIso; // 1..7 (1=Pazartesi)

        foreach ($employees as $employee) {
            $workDays = $employee->work_days ?: [1, 2, 3, 4, 5, 6, 7];

            if (! in_array($dayOfWeek, $workDays, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Slot, tanımlıysa personelin kişisel çalışma saatleri içinde olmalı.
     *
     * @param  Collection<int, Employee>  $employees
     */
    private function slotFitsEmployees(
        $employees,
        CarbonImmutable $slotStart,
        CarbonImmutable $slotEnd,
        string $timezone,
    ): bool {
        foreach ($employees as $employee) {
            if (! $employee->work_start || ! $employee->work_end) {
                continue;
            }

            $personalStart = $this->timeOn($slotStart->setTimezone($timezone), $employee->work_start, $timezone);
            $personalEnd = $this->timeOn($slotStart->setTimezone($timezone), $employee->work_end, $timezone);

            if ($slotStart->lt($personalStart) || $slotEnd->gt($personalEnd)) {
                return false;
            }
        }

        return true;
    }

    private function timeOn(CarbonImmutable $day, string $time, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::parse($day->toDateString().' '.$time, $timezone)->utc();
    }
}
