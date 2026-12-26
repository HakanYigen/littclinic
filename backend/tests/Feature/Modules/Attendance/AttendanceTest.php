<?php

namespace Tests\Feature\Modules\Attendance;

use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\Models\EmployeeAttendance;
use App\Modules\Attendance\Models\EmployeeLeave;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FAZ 7 kabul testleri: kendi giriş/çıkışı, açık vardiyada ikinci giriş
 * engeli, çıkışsız tamamlanma yok, yönetici düzeltmesi eski kaydı korur,
 * başka personelin verisine yetki kontrolü.
 */
class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private function employeeFor(User $user): Employee
    {
        return Employee::factory()->create(['user_id' => $user->id]);
    }

    private function clockedIn(User $user): EmployeeAttendance
    {
        $this->actingAs($user);
        $this->postJson('/api/v1/attendance/clock-in')->assertCreated();

        return EmployeeAttendance::query()->latest('id')->firstOrFail();
    }

    public function test_staff_can_clock_in_and_out_with_server_timestamps(): void
    {
        $user = $this->actingAsRole('staff');
        $this->employeeFor($user);

        $this->postJson('/api/v1/attendance/clock-in')
            ->assertCreated()
            ->assertJsonPath('data.is_open', true)
            ->assertJsonPath('data.clock_out_at', null);

        $this->travel(90)->minutes();

        $this->postJson('/api/v1/attendance/clock-out')
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->assertSame(90, EmployeeAttendance::query()->firstOrFail()->workedMinutes());
    }

    public function test_second_clock_in_is_blocked_while_open(): void
    {
        $user = $this->actingAsRole('staff');
        $this->employeeFor($user);

        $this->postJson('/api/v1/attendance/clock-in')->assertCreated();

        $this->postJson('/api/v1/attendance/clock-in')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attendance');

        $this->assertSame(1, EmployeeAttendance::query()->count());
    }

    public function test_clock_out_without_clock_in_is_rejected(): void
    {
        $user = $this->actingAsRole('staff');
        $this->employeeFor($user);

        $this->postJson('/api/v1/attendance/clock-out')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attendance');
    }

    public function test_user_without_employee_record_gets_clear_error(): void
    {
        $this->actingAsRole('staff'); // employee kaydı yok

        $this->postJson('/api/v1/attendance/clock-in')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('employee');
    }

    public function test_staff_cannot_list_all_attendance_records(): void
    {
        $this->actingAsRole('staff');

        $this->getJson('/api/v1/attendance')->assertForbidden();
    }

    public function test_correction_request_requires_reason_and_does_not_change_record(): void
    {
        $staff = $this->actingAsRole('staff');
        $this->employeeFor($staff);
        $attendance = $this->clockedIn($staff);
        $originalClockIn = $attendance->clock_in_at->toIso8601String();

        $admin = $this->actingAsRole('business_admin');

        $this->postJson("/api/v1/attendance/{$attendance->id}/corrections", [
            'clock_out_at' => now()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->postJson("/api/v1/attendance/{$attendance->id}/corrections", [
            'clock_out_at' => now()->addHour()->toIso8601String(),
            'reason' => 'Çıkış yapmayı unuttu',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        // Kayıt henüz DEĞİŞMEDİ
        $this->assertSame($originalClockIn, $attendance->fresh()->clock_in_at->toIso8601String());
        $this->assertNull($attendance->fresh()->clock_out_at);

        $this->assertSame(1, AttendanceCorrection::query()->count());
        $this->assertSame($admin->id, AttendanceCorrection::query()->firstOrFail()->requested_by);
    }

    public function test_approving_correction_applies_change_and_preserves_old_values(): void
    {
        $staff = $this->actingAsRole('staff');
        $this->employeeFor($staff);
        $attendance = $this->clockedIn($staff);
        $before = $attendance->clock_in_at->toIso8601String();

        $admin = $this->actingAsRole('business_admin');

        $newOut = now()->addHours(2)->toIso8601String();

        $correctionId = $this->postJson("/api/v1/attendance/{$attendance->id}/corrections", [
            'clock_out_at' => $newOut,
            'reason' => 'Çıkış unutuldu',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/attendance/corrections/{$correctionId}/decide", [
            'decision' => 'approved',
            'notes' => 'Kontrol edildi',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $fresh = $attendance->fresh();
        $this->assertNotNull($fresh->clock_out_at);
        $this->assertSame('corrected', $fresh->status);
        // Eski değer düzeltme kaydında korunuyor
        $this->assertSame($before, AttendanceCorrection::query()->findOrFail($correctionId)->before['clock_in_at']);

        $this->assertDatabaseHas('attendance_approvals', [
            'attendance_correction_id' => $correctionId,
            'approved_by' => $admin->id,
            'decision' => 'approved',
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.correction.approved']);

        // İkinci karar reddedilir
        $this->postJson("/api/v1/attendance/corrections/{$correctionId}/decide", ['decision' => 'rejected'])
            ->assertUnprocessable();
    }

    public function test_rejecting_correction_leaves_attendance_unchanged(): void
    {
        $staff = $this->actingAsRole('staff');
        $this->employeeFor($staff);
        $attendance = $this->clockedIn($staff);

        $this->actingAsRole('business_admin');

        $correctionId = $this->postJson("/api/v1/attendance/{$attendance->id}/corrections", [
            'clock_out_at' => now()->addHour()->toIso8601String(),
            'reason' => 'Talep',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/attendance/corrections/{$correctionId}/decide", ['decision' => 'rejected'])
            ->assertOk();

        $this->assertNull($attendance->fresh()->clock_out_at);
    }

    public function test_monthly_report_and_csv_export(): void
    {
        $staff = $this->actingAsRole('staff');
        $this->employeeFor($staff);

        $this->postJson('/api/v1/attendance/clock-in')->assertCreated();
        $this->travel(90)->minutes();
        $this->postJson('/api/v1/attendance/clock-out')->assertOk();

        $this->actingAsRole('business_admin');

        $month = now()->setTimezone('Europe/Istanbul')->format('Y-m');

        $report = $this->getJson("/api/v1/attendance/report?month={$month}")->assertOk()->json();
        $this->assertSame(90, $report['meta']['total_minutes']);

        $csv = $this->get("/api/v1/attendance/report/export?month={$month}")->assertOk();
        $content = $csv->streamedContent();
        $this->assertStringContainsString('Personel;Tarih', $content);
        $this->assertStringContainsString('1.50', $content); // 90 dk = 1.50 saat
    }

    public function test_staff_cannot_access_reports(): void
    {
        $this->actingAsRole('staff');

        $this->getJson('/api/v1/attendance/report')->assertForbidden();
    }

    public function test_shift_creation_shows_in_self_screen(): void
    {
        $staff = $this->actingAsRole('staff');
        $employee = $this->employeeFor($staff);

        $this->actingAsRole('business_admin');
        $this->postJson('/api/v1/attendance/shifts', [
            'employee_id' => $employee->id,
            'starts_at' => now()->subMinutes(5)->toIso8601String(),
            'ends_at' => now()->addHours(5)->toIso8601String(),
            'note' => 'Gündüz vardiyası',
        ])->assertCreated();

        $this->actingAs($staff);
        $this->getJson('/api/v1/attendance/me')
            ->assertOk()
            ->assertJsonCount(1, 'data.today_shifts');
    }

    public function test_leave_flow_and_active_leave_on_self_screen(): void
    {
        $staff = $this->actingAsRole('staff');
        $employee = $this->employeeFor($staff);

        $this->actingAsRole('business_admin');

        $leaveId = $this->postJson('/api/v1/attendance/leaves', [
            'employee_id' => $employee->id,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(2)->toDateString(),
            'type' => 'annual',
            'reason' => 'Yıllık izin',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/attendance/leaves/{$leaveId}/decide", ['decision' => 'approved'])->assertOk();

        $this->assertSame('approved', EmployeeLeave::query()->findOrFail($leaveId)->status);

        $this->actingAs($staff);
        $this->getJson('/api/v1/attendance/me')
            ->assertOk()
            ->assertJsonPath('data.active_leave.type', 'annual');
    }
}
