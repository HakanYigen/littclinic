<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Modules\Attendance\Models\EmployeeAttendance;
use App\Modules\Users\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

/**
 * Aylık maaş / hak ediş özeti: tamamlanmış puantaj süresi × saatlik ücret.
 * Saatlik ücret ve ödenecek tutar yalnızca süper admin'e açıktır (D-069).
 */
class SalaryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasRole('super_admin'), 403, 'Maaş bilgilerini yalnızca süper admin görüntüleyebilir.');

        $month = (string) $request->query('month', now()->format('Y-m'));

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            throw ValidationException::withMessages(['month' => ['Geçersiz ay. Ay biçimi YYYY-AA olmalıdır.']]);
        }

        $timezone = config('littclinic.timezone', 'Europe/Istanbul');
        $start = CarbonImmutable::parse($month.'-01', $timezone)->startOfMonth();
        $end = $start->endOfMonth();

        $employees = Employee::query()
            ->with('user:id,name,email')
            ->where('is_active', true)
            ->get();

        $attendance = EmployeeAttendance::query()
            ->whereBetween('clock_in_at', [$start->utc(), $end->utc()])
            ->get()
            ->groupBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($attendance, $timezone): array {
            $records = $attendance->get($employee->id, collect());
            $closed = $records->filter(fn (EmployeeAttendance $record) => $record->clock_out_at !== null);
            $totalMinutes = (int) $closed->sum(fn (EmployeeAttendance $record) => max(0, (int) $record->workedMinutes()));
            $rate = $employee->hourly_rate;

            return [
                'employee_id' => $employee->id,
                'name' => $employee->display_name,
                'job_title' => $employee->job_title,
                'email' => $employee->user?->email,
                'hourly_rate' => $rate,
                'days' => $closed
                    ->map(fn (EmployeeAttendance $record) => $record->clock_in_at->setTimezone($timezone)->toDateString())
                    ->unique()
                    ->count(),
                'total_minutes' => $totalMinutes,
                'total_hours' => number_format($totalMinutes / 60, 2, '.', ''),
                'payable' => $this->payable($totalMinutes, $rate),
                'open_records' => $records->count() - $closed->count(),
            ];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $totalMinutes = (int) $rows->sum('total_minutes');

        return response()->json([
            'data' => [
                'month' => $month,
                'employees' => $rows,
                'totals' => [
                    'employees' => $rows->count(),
                    'total_minutes' => $totalMinutes,
                    'total_hours' => number_format($totalMinutes / 60, 2, '.', ''),
                    'total_payable' => number_format(round($rows->sum(fn (array $row) => (float) ($row['payable'] ?? 0)), 2), 2, '.', ''),
                    'missing_rate' => $rows->whereNull('hourly_rate')->count(),
                    'open_records' => (int) $rows->sum('open_records'),
                ],
            ],
        ]);
    }

    private function payable(int $totalMinutes, mixed $hourlyRate): ?string
    {
        if ($hourlyRate === null || $hourlyRate === '') {
            return null;
        }

        return number_format(round(($totalMinutes / 60) * (float) $hourlyRate, 2), 2, '.', '');
    }
}
