<?php

namespace Tests\Feature\Modules\Reports;

use App\Modules\Attendance\Models\EmployeeAttendance;
use App\Modules\Users\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Maaşlar ekranı: tamamlanmış puantaj süresi × saatlik ücret; yalnızca süper admin.
 */
class SalaryReportTest extends TestCase
{
    use RefreshDatabase;

    private function attendance(Employee $employee, string $day, string $in, string $out): void
    {
        EmployeeAttendance::query()->create([
            'employee_id' => $employee->id,
            'clock_in_at' => CarbonImmutable::parse("{$day} {$in}", 'Europe/Istanbul')->utc(),
            'clock_out_at' => CarbonImmutable::parse("{$day} {$out}", 'Europe/Istanbul')->utc(),
            'clock_in_by' => $employee->user_id,
            'clock_out_by' => $employee->user_id,
            'status' => 'completed',
        ]);
    }

    public function test_super_admin_sees_monthly_salaries_from_hourly_rate_and_worked_hours(): void
    {
        $this->actingAsRole('super_admin');

        $month = now('Europe/Istanbul')->format('Y-m');
        $day = now('Europe/Istanbul')->startOfMonth()->toDateString();
        $nextDay = now('Europe/Istanbul')->startOfMonth()->addDay()->toDateString();

        $employee = Employee::factory()->create(['job_title' => 'Fizyoterapist', 'hourly_rate' => '200.00']);
        $withoutRate = Employee::factory()->create(['job_title' => 'Diyetisyen', 'hourly_rate' => null]);

        // 1,5 saat + 2 saat = 3,5 saat × 200 = 700,00
        $this->attendance($employee, $day, '09:00', '10:30');
        $this->attendance($employee, $nextDay, '09:00', '11:00');
        // Açık kayıt ödenecek tutara dahil edilmez.
        EmployeeAttendance::query()->create([
            'employee_id' => $employee->id,
            'clock_in_at' => CarbonImmutable::parse("{$day} 13:00", 'Europe/Istanbul')->utc(),
            'clock_in_by' => $employee->user_id,
            'status' => 'open',
        ]);
        // Ücreti tanımsız personelin 2 saati var; payable null döner.
        $this->attendance($withoutRate, $day, '10:00', '12:00');

        $response = $this->getJson("/api/v1/reports/salaries?month={$month}")->assertOk();

        $rows = collect($response->json('data.employees'));
        $row = $rows->firstWhere('employee_id', $employee->id);
        $this->assertSame('200.00', $row['hourly_rate']);
        $this->assertSame(2, $row['days']);
        $this->assertSame('3.50', $row['total_hours']);
        $this->assertSame('700.00', $row['payable']);
        $this->assertSame(1, $row['open_records']);
        $this->assertSame($employee->user->email, $row['email']);
        $this->assertArrayHasKey('job_title', $row);

        $noRateRow = $rows->firstWhere('employee_id', $withoutRate->id);
        $this->assertNull($noRateRow['hourly_rate']);
        $this->assertNull($noRateRow['payable']);
        $this->assertSame('2.00', $noRateRow['total_hours']);

        $response->assertJsonPath('data.totals.total_payable', '700.00')
            ->assertJsonPath('data.totals.total_hours', '5.50')
            ->assertJsonPath('data.totals.missing_rate', 1)
            ->assertJsonPath('data.totals.open_records', 1);

        // Başka aya ait kayıtlar bu ayın toplamına girmez.
        $otherMonth = now('Europe/Istanbul')->startOfMonth()->subMonth()->format('Y-m');
        $this->getJson("/api/v1/reports/salaries?month={$otherMonth}")
            ->assertOk()
            ->assertJsonPath('data.totals.total_hours', '0.00')
            ->assertJsonPath('data.totals.total_payable', '0.00');
    }

    public function test_only_super_admin_can_view_salaries(): void
    {
        $this->actingAsRole('business_admin');

        $this->getJson('/api/v1/reports/salaries')->assertForbidden();

        $this->actingAsRole('staff');
        $this->getJson('/api/v1/reports/salaries')->assertForbidden();

        $this->actingAsRole('super_admin');
        $this->getJson('/api/v1/reports/salaries?month=2026-13')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('month');
    }
}
