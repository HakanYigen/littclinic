<?php

namespace Tests\Feature\Modules\Users;

use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kullanıcı ↔ personel kaydı bağlama: puantaj giriş/çıkışı kullanıcının
 * bağlı olduğu personel kaydı üzerinden yürür.
 */
class UserEmployeeLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_link_and_unlink_user_to_employee(): void
    {
        $this->actingAsRole('business_admin');

        $user = User::factory()->create(['name' => 'Yeni Personel']);
        $employee = Employee::factory()->create(['user_id' => null]);

        $this->patchJson("/api/v1/users/{$user->id}/employee", ['employee_id' => $employee->id])
            ->assertOk()
            ->assertJsonPath('data.employee.id', $employee->id);
        $this->assertSame($user->id, $employee->fresh()->user_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'users.employee.link']);

        // Kullanıcı listesinde bağlı personel bilgisi döner
        $listed = collect($this->getJson('/api/v1/users')->assertOk()->json('data'))->firstWhere('id', $user->id);
        $this->assertSame($employee->id, $listed['employee']['id']);

        // Bağlantıyı kaldır
        $this->patchJson("/api/v1/users/{$user->id}/employee", ['employee_id' => null])
            ->assertOk()
            ->assertJsonPath('data.employee', null);
        $this->assertNull($employee->fresh()->user_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'users.employee.unlink']);
    }

    public function test_user_can_be_linked_to_only_one_employee(): void
    {
        $this->actingAsRole('business_admin');

        $user = User::factory()->create();
        $first = Employee::factory()->create(['user_id' => $user->id]);
        $second = Employee::factory()->create(['user_id' => null]);

        $this->patchJson("/api/v1/users/{$user->id}/employee", ['employee_id' => $second->id])
            ->assertOk();

        $this->assertNull($first->fresh()->user_id);
        $this->assertSame($user->id, $second->fresh()->user_id);
        $this->assertSame($second->id, $user->fresh()->employee?->id);
    }

    public function test_employee_linked_to_another_user_cannot_be_claimed(): void
    {
        $this->actingAsRole('business_admin');

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $employee = Employee::factory()->create(['user_id' => $owner->id]);

        $this->patchJson("/api/v1/users/{$other->id}/employee", ['employee_id' => $employee->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id');

        $this->assertSame($owner->id, $employee->fresh()->user_id);
        $this->assertNull($other->fresh()->employee);
    }

    public function test_employee_list_exposes_link_state(): void
    {
        $this->actingAsRole('business_admin');

        $user = User::factory()->create(['name' => 'Bağlı Kullanıcı']);
        $employee = Employee::factory()->create(['user_id' => $user->id]);

        $item = collect($this->getJson('/api/v1/employees')->assertOk()->json('data'))->firstWhere('id', $employee->id);

        $this->assertSame($user->id, $item['user_id']);
        $this->assertSame($user->id, $item['linked_user']['id']);
    }

    public function test_non_admin_roles_cannot_link_employee(): void
    {
        $this->actingAsRole('staff');

        $user = User::factory()->create();
        $employee = Employee::factory()->create(['user_id' => null]);

        $this->patchJson("/api/v1/users/{$user->id}/employee", ['employee_id' => $employee->id])
            ->assertForbidden();

        $this->assertNull($employee->fresh()->user_id);
    }
}
