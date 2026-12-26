<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Users\Models\Employee;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

class AttendanceSelfController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly AttendanceService $attendance) {}

    public function me(Request $request): JsonResponse
    {
        $this->authorize('attendance.self.clock');

        return response()->json(['data' => $this->attendance->today($this->employee($request))]);
    }

    public function clockIn(Request $request): JsonResponse
    {
        $this->authorize('attendance.self.clock');

        $attendance = $this->attendance->clockIn($this->employee($request), $request->user());

        return response()->json(['data' => $this->attendance->payload($attendance)], 201);
    }

    public function clockOut(Request $request): JsonResponse
    {
        $this->authorize('attendance.self.clock');

        $attendance = $this->attendance->clockOut($this->employee($request), $request->user());

        return response()->json(['data' => $this->attendance->payload($attendance)]);
    }

    private function employee(Request $request): Employee
    {
        $employee = $request->user()->employee;

        if (! $employee) {
            throw ValidationException::withMessages([
                'employee' => ['Bu kullanıcıya bağlı personel kaydı yok. Yöneticinizle iletişime geçin.'],
            ]);
        }

        return $employee;
    }
}
