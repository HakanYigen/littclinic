<?php

namespace Tests\Feature\Modules\Users;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Eski personel kayıtlarının silinmesi (soft delete) ve geçmiş bağlantıların korunması.
 */
class StaffDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_staff_and_history_remains_intact(): void
    {
        $this->actingAsRole('business_admin');

        $user = User::factory()->create(['name' => 'Eski Personel']);
        $employee = Employee::factory()->create(['user_id' => $user->id, 'job_title' => 'Fizyoterapist']);

        $patient = Patient::factory()->create();
        $appointment = Appointment::query()->create([
            'patient_id' => $patient->id,
            'start_at' => now()->subDay()->setTime(10, 0),
            'end_at' => now()->subDay()->setTime(11, 0),
            'status' => 'completed',
            'location_type' => 'center',
        ]);
        $appointment->employees()->sync([$employee->id]);

        $this->deleteJson("/api/v1/reports/staff/{$employee->id}")->assertOk();

        // Personel listeden kalkar, kayıt soft-delete olur
        $this->assertSoftDeleted('employees', ['id' => $employee->id]);
        $this->getJson('/api/v1/reports/staff')
            ->assertOk()
            ->assertJsonMissing(['id' => $employee->id]);
        $this->getJson('/api/v1/employees')
            ->assertOk()
            ->assertJsonMissing(['id' => $employee->id]);
        $this->getJson("/api/v1/reports/staff/{$employee->id}")->assertNotFound();

        // Kullanıcı hesabı silinmez
        $this->assertDatabaseHas('users', ['id' => $user->id]);

        // Geçmiş randevuda personel adı korunur
        $this->getJson("/api/v1/appointments/{$appointment->id}")
            ->assertOk()
            ->assertJsonPath('data.employees.0.id', $employee->id)
            ->assertJsonPath('data.employees.0.name', 'Eski Personel');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reports.staff.delete',
            'subject_id' => $employee->id,
        ]);
    }

    public function test_staff_cannot_delete_employee(): void
    {
        $this->actingAsRole('staff');

        $employee = Employee::factory()->create();
        $this->deleteJson("/api/v1/reports/staff/{$employee->id}")->assertForbidden();
        $this->assertNotSoftDeleted('employees', ['id' => $employee->id]);
    }

    public function test_user_cannot_delete_own_linked_employee_record(): void
    {
        $admin = $this->actingAsRole('business_admin');
        $employee = Employee::factory()->create(['user_id' => $admin->id]);

        $this->deleteJson("/api/v1/reports/staff/{$employee->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('employee');

        $this->assertNotSoftDeleted('employees', ['id' => $employee->id]);
    }

    public function test_employee_list_excludes_passive_and_unlinked_staff(): void
    {
        $this->actingAsRole('business_admin');

        $activeUser = User::factory()->create(['name' => 'Aktif Personel']);
        $active = Employee::factory()->create(['user_id' => $activeUser->id, 'employment_status' => Employee::STATUS_ACTIVE, 'is_active' => true]);

        $passiveUser = User::factory()->create(['name' => 'Pasif Personel']);
        $passive = Employee::factory()->create(['user_id' => $passiveUser->id, 'employment_status' => Employee::STATUS_INACTIVE, 'is_active' => true]);

        $unlinked = Employee::factory()->create(['user_id' => null, 'employment_status' => Employee::STATUS_ACTIVE, 'is_active' => true]);

        $ids = collect($this->getJson('/api/v1/employees?assignable=1')->assertOk()->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($active->id));
        $this->assertFalse($ids->contains($passive->id));
        $this->assertFalse($ids->contains($unlinked->id));

        // Varsayılan liste (Kullanıcılar → personel bağlama) adsız kaydı korur.
        $allIds = collect($this->getJson('/api/v1/employees')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($allIds->contains($unlinked->id));
        $this->assertFalse($allIds->contains($passive->id));
    }

    public function test_only_super_admin_can_delete_staff_linked_to_super_admin(): void
    {
        $this->actingAsRole('business_admin');

        $superAdmin = User::factory()->create(['name' => 'Baş Admin']);
        $superAdmin->roles()->attach(Role::query()->where('slug', 'super_admin')->firstOrFail());
        $employee = Employee::factory()->create(['user_id' => $superAdmin->id]);

        $this->deleteJson("/api/v1/reports/staff/{$employee->id}")->assertForbidden();
        $this->assertNotSoftDeleted('employees', ['id' => $employee->id]);

        $this->actingAsRole('super_admin');
        $this->deleteJson("/api/v1/reports/staff/{$employee->id}")->assertOk();
        $this->assertSoftDeleted('employees', ['id' => $employee->id]);
    }
}
