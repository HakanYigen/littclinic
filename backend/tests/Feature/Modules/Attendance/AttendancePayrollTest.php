<?php

namespace Tests\Feature\Modules\Attendance;

use App\Modules\Users\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Saatlik ücret ve toplam ödenecek tutar yalnızca süper admin tarafından
 * görülür/düzenlenir; işletme yöneticisi (business_admin) dahil diğer roller
 * bu alanları ne görebilir ne de değiştirebilir.
 */
class AttendancePayrollTest extends TestCase
{
    use RefreshDatabase;

    private function workedEmployee(int $minutes = 90, ?string $rate = null): Employee
    {
        $staff = $this->actingAsRole('staff');
        $employee = Employee::factory()->create([
            'user_id' => $staff->id,
            'hourly_rate' => $rate,
        ]);

        $this->postJson('/api/v1/attendance/clock-in')->assertCreated();
        $this->travel($minutes)->minutes();
        $this->postJson('/api/v1/attendance/clock-out')->assertOk();

        return $employee;
    }

    public function test_super_admin_can_set_hourly_rate_and_sees_payable_in_report(): void
    {
        $employee = $this->workedEmployee(90);

        $this->actingAsRole('super_admin');

        $this->patchJson("/api/v1/reports/staff/{$employee->id}/profile", [
            'hourly_rate' => 200,
        ])->assertOk();

        $this->assertSame('200.00', $employee->fresh()->hourly_rate);

        $this->getJson("/api/v1/reports/staff/{$employee->id}")
            ->assertOk()
            ->assertJsonPath('data.profile.hourly_rate', '200.00');

        $month = now()->setTimezone('Europe/Istanbul')->format('Y-m');

        $report = $this->getJson("/api/v1/attendance/report?month={$month}")
            ->assertOk()
            ->json();

        $this->assertSame('200.00', $report['data'][0]['hourly_rate']);
        $this->assertSame('300.00', $report['data'][0]['payable']); // 1,5 saat × 200
        $this->assertSame('200.00', $report['summary'][0]['hourly_rate']);
        $this->assertSame('300.00', $report['summary'][0]['payable']);
        $this->assertSame('300.00', $report['meta']['total_payable']);

        $csv = $this->get("/api/v1/attendance/report/export?month={$month}")->assertOk()->streamedContent();
        $this->assertStringContainsString('Saatlik Ücret', $csv);
        $this->assertStringContainsString('Ödenecek Tutar', $csv);
        $this->assertStringContainsString('200.00;300.00', $csv);
    }

    public function test_business_admin_cannot_see_or_change_hourly_rate(): void
    {
        $employee = $this->workedEmployee(90, '150.00');
        $month = now()->setTimezone('Europe/Istanbul')->format('Y-m');

        $this->actingAsRole('business_admin');

        // Saatlik ücret alanı gönderilirse 403
        $this->patchJson("/api/v1/reports/staff/{$employee->id}/profile", [
            'hourly_rate' => 999,
        ])->assertForbidden();

        // Diğer alanlar düzenlenebilir; ücret değişmez
        $this->patchJson("/api/v1/reports/staff/{$employee->id}/profile", [
            'job_title' => 'Kıdemli Fizyoterapist',
        ])->assertOk();
        $this->assertSame('150.00', $employee->fresh()->hourly_rate);

        // Profil yanıtında ücret alanı hiç yok
        $profile = $this->getJson("/api/v1/reports/staff/{$employee->id}")->assertOk()->json('data.profile');
        $this->assertArrayNotHasKey('hourly_rate', $profile);

        // Raporda ücret/ödenecek alanları hiç yok
        $report = $this->getJson("/api/v1/attendance/report?month={$month}")->assertOk()->json();
        $this->assertArrayNotHasKey('hourly_rate', $report['data'][0]);
        $this->assertArrayNotHasKey('payable', $report['data'][0]);
        $this->assertArrayNotHasKey('hourly_rate', $report['summary'][0]);
        $this->assertArrayNotHasKey('payable', $report['summary'][0]);
        $this->assertArrayNotHasKey('total_payable', $report['meta']);

        $csv = $this->get("/api/v1/attendance/report/export?month={$month}")->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Saatlik Ücret', $csv);
        $this->assertStringNotContainsString('Ödenecek Tutar', $csv);
    }

    public function test_report_without_rate_returns_null_payable_for_super_admin(): void
    {
        $this->workedEmployee(60);

        $this->actingAsRole('super_admin');

        $month = now()->setTimezone('Europe/Istanbul')->format('Y-m');

        $this->getJson("/api/v1/attendance/report?month={$month}")
            ->assertOk()
            ->assertJsonPath('data.0.hourly_rate', null)
            ->assertJsonPath('data.0.payable', null)
            ->assertJsonPath('meta.total_payable', '0.00');
    }
}
