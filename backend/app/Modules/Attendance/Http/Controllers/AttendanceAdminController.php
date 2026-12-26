<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Http\Requests\AttendanceCorrectionStoreRequest;
use App\Modules\Attendance\Http\Requests\CorrectionDecideRequest;
use App\Modules\Attendance\Http\Requests\LeaveDecideRequest;
use App\Modules\Attendance\Http\Requests\LeaveStoreRequest;
use App\Modules\Attendance\Http\Requests\ShiftStoreRequest;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\Models\EmployeeAttendance;
use App\Modules\Attendance\Models\EmployeeLeave;
use App\Modules\Attendance\Models\EmployeeShift;
use App\Modules\Attendance\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceAdminController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly AttendanceService $attendance) {}

    /**
     * Puantaj kayıtları (filtreli).
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('attendance.manage');

        $query = EmployeeAttendance::query()
            ->with('employee.user:id,name')
            ->orderByDesc('clock_in_at');

        if ($employeeId = $request->query('employee_id')) {
            $query->where('employee_id', (int) $employeeId);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($from = $request->query('date_from')) {
            $query->where('clock_in_at', '>=', CarbonImmutable::parse((string) $from, config('littclinic.timezone'))->startOfDay()->utc());
        }

        if ($to = $request->query('date_to')) {
            $query->where('clock_in_at', '<=', CarbonImmutable::parse((string) $to, config('littclinic.timezone'))->endOfDay()->utc());
        }

        return response()->json([
            'data' => $query->limit(200)->get()->map(fn (EmployeeAttendance $record) => $this->attendance->payload($record) + [
                'employee_name' => $record->employee?->display_name,
            ]),
        ]);
    }

    public function requestCorrection(AttendanceCorrectionStoreRequest $request, EmployeeAttendance $attendance): JsonResponse
    {
        $this->authorize('attendance.manage');

        $correction = $this->attendance->requestCorrection($attendance, $request->validated(), $request->user());

        return response()->json(['data' => $this->correctionPayload($correction)], 201);
    }

    public function corrections(Request $request): JsonResponse
    {
        $this->authorize('attendance.manage');

        $query = AttendanceCorrection::query()
            ->with(['attendance.employee.user:id,name', 'requester:id,name', 'reviewer:id,name', 'approval'])
            ->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json([
            'data' => $query->limit(100)->get()->map(fn (AttendanceCorrection $correction) => $this->correctionPayload($correction)),
        ]);
    }

    public function decideCorrection(CorrectionDecideRequest $request, AttendanceCorrection $correction): JsonResponse
    {
        $this->authorize('attendance.manage');

        $correction = $this->attendance->decideCorrection(
            $correction,
            (string) $request->input('decision'),
            $request->input('notes'),
            $request->user(),
        );

        return response()->json(['data' => $this->correctionPayload($correction)]);
    }

    /*
    |---------------------------------------------------------------
    | Vardiyalar
    |---------------------------------------------------------------
    */

    public function shifts(Request $request): JsonResponse
    {
        $this->authorize('attendance.manage');

        $query = EmployeeShift::query()
            ->with('employee.user:id,name')
            ->orderByDesc('starts_at');

        if ($employeeId = $request->query('employee_id')) {
            $query->where('employee_id', (int) $employeeId);
        }

        return response()->json([
            'data' => $query->limit(100)->get()->map(fn (EmployeeShift $shift) => [
                'id' => $shift->id,
                'employee_id' => $shift->employee_id,
                'employee_name' => $shift->employee?->display_name,
                'starts_at' => $shift->starts_at?->toIso8601String(),
                'ends_at' => $shift->ends_at?->toIso8601String(),
                'note' => $shift->note,
                'is_active' => $shift->is_active,
            ]),
        ]);
    }

    public function storeShift(ShiftStoreRequest $request): JsonResponse
    {
        $this->authorize('attendance.manage');

        $shift = EmployeeShift::query()->create($request->validated());

        return response()->json(['data' => ['id' => $shift->id]], 201);
    }

    /*
    |---------------------------------------------------------------
    | İzinler
    |---------------------------------------------------------------
    */

    public function leaves(Request $request): JsonResponse
    {
        $this->authorize('attendance.manage');

        $query = EmployeeLeave::query()
            ->with(['employee.user:id,name', 'approver:id,name'])
            ->orderByDesc('starts_on');

        if ($employeeId = $request->query('employee_id')) {
            $query->where('employee_id', (int) $employeeId);
        }

        return response()->json([
            'data' => $query->limit(100)->get()->map(fn (EmployeeLeave $leave) => [
                'id' => $leave->id,
                'employee_name' => $leave->employee?->display_name,
                'starts_on' => $leave->starts_on?->toDateString(),
                'ends_on' => $leave->ends_on?->toDateString(),
                'type' => $leave->type,
                'status' => $leave->status,
                'reason' => $leave->reason,
                'approved_by' => $leave->approver?->name,
            ]),
        ]);
    }

    public function storeLeave(LeaveStoreRequest $request): JsonResponse
    {
        $this->authorize('attendance.manage');

        $leave = EmployeeLeave::query()->create($request->validated() + ['status' => 'pending']);

        return response()->json(['data' => ['id' => $leave->id]], 201);
    }

    public function decideLeave(LeaveDecideRequest $request, EmployeeLeave $leave): JsonResponse
    {
        $this->authorize('attendance.manage');

        $leave->forceFill([
            'status' => $request->input('decision'),
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ])->save();

        return response()->json(['data' => ['id' => $leave->id, 'status' => $leave->status]]);
    }

    /*
    |---------------------------------------------------------------
    | Raporlar
    |---------------------------------------------------------------
    */

    public function report(Request $request): JsonResponse
    {
        $this->authorize('attendance.reports.view');

        $month = (string) $request->query('month', now()->format('Y-m'));
        $employeeId = $request->query('employee_id') ? (int) $request->query('employee_id') : null;

        $rows = $this->attendance->monthlyReport($month, $employeeId, $request->user());
        $summary = $this->attendance->summarizeMonthly($rows, $request->user());

        $meta = [
            'month' => $month,
            'total_minutes' => array_sum(array_column($rows, 'total_minutes')),
            'row_count' => count($rows),
        ];

        // Saatlik ücret ve toplam ödenecek tutar yalnızca süper admin raporunda yer alır.
        if ($request->user()->hasRole('super_admin')) {
            $meta['total_payable'] = number_format(
                round(array_sum(array_map(fn (array $row): float => (float) ($row['payable'] ?? 0), $rows)), 2),
                2,
                '.',
                '',
            );
        }

        return response()->json([
            'data' => $rows,
            'summary' => $summary,
            'meta' => $meta,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('attendance.reports.view');

        $month = (string) $request->query('month', now()->format('Y-m'));
        $employeeId = $request->query('employee_id') ? (int) $request->query('employee_id') : null;
        $showWage = $request->user()->hasRole('super_admin');

        $rows = $this->attendance->monthlyReport($month, $employeeId, $request->user());

        return response()->streamDownload(function () use ($rows, $showWage): void {
            $out = fopen('php://output', 'w');
            // Excel'in UTF-8 Türkçe karakterleri doğru okuması için BOM
            fwrite($out, "\xEF\xBB\xBF");
            $header = ['Personel', 'Tarih', 'İlk Giriş', 'Son Çıkış', 'Toplam Saat'];
            if ($showWage) {
                $header[] = 'Saatlik Ücret';
                $header[] = 'Ödenecek Tutar';
            }
            $header[] = 'Açık Kayıt';
            fputcsv($out, $header, ';');

            foreach ($rows as $row) {
                $line = [
                    $row['employee_name'],
                    $row['date'],
                    $row['first_in'],
                    $row['last_out'] ?? '',
                    $row['total_hours'],
                ];
                if ($showWage) {
                    $line[] = $row['hourly_rate'] ?? '';
                    $line[] = $row['payable'] ?? '';
                }
                $line[] = $row['has_open'] ? 'Evet' : 'Hayır';
                fputcsv($out, $line, ';');
            }
            fclose($out);
        }, "puantaj-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function correctionPayload(AttendanceCorrection $correction): array
    {
        return [
            'id' => $correction->id,
            'attendance_id' => $correction->attendance_id,
            'employee_name' => $correction->attendance?->employee?->display_name,
            'requester' => $correction->requester?->name,
            'reason' => $correction->reason,
            'before' => $correction->before,
            'after' => $correction->after,
            'status' => $correction->status,
            'reviewed_by' => $correction->reviewer?->name,
            'reviewed_at' => $correction->reviewed_at?->toIso8601String(),
            'approval' => $correction->approval ? [
                'decision' => $correction->approval->decision,
                'notes' => $correction->approval->notes,
                'by' => $correction->approval->approver?->name,
            ] : null,
            'created_at' => $correction->created_at?->toIso8601String(),
        ];
    }
}
