<?php

namespace Tests\Feature\Modules\Reports;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_history_lists_actions_performed_by_employee(): void
    {
        $employee = Employee::factory()->create();

        AuditLog::query()->create([
            'actor_type' => User::class,
            'actor_id' => $employee->user_id,
            'action' => 'appointments.create',
            'subject_type' => Appointment::class,
            'subject_id' => 99,
            'metadata' => ['source' => 'test'],
        ]);

        $this->actingAsRole('business_admin');

        $this->getJson("/api/v1/reports/staff/{$employee->id}/history")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action_label', 'Randevu oluşturuldu')
            ->assertJsonPath('data.0.subject.label', 'Randevu')
            ->assertJsonPath('data.0.metadata.source', 'test');
    }

    public function test_staff_history_requires_staff_view_permission(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAsRole('finance_manager');

        $this->getJson("/api/v1/reports/staff/{$employee->id}/history")->assertForbidden();
    }
}
