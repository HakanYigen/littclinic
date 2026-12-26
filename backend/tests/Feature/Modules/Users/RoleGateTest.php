<?php

namespace Tests\Feature\Modules\Users;

use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleGateTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $slug): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('slug', $slug)->firstOrFail());

        return $user;
    }

    public function test_user_without_permission_cannot_list_users(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/users')->assertForbidden();
    }

    public function test_reception_cannot_list_users(): void
    {
        Sanctum::actingAs($this->userWithRole('reception'));

        $this->getJson('/api/v1/users')->assertForbidden();
    }

    public function test_super_admin_can_list_users(): void
    {
        Sanctum::actingAs($this->userWithRole('super_admin'));

        $this->getJson('/api/v1/users')->assertOk();
    }

    public function test_super_admin_has_every_permission(): void
    {
        $admin = $this->userWithRole('super_admin');

        $this->assertTrue($admin->hasPermission('finance.reports.view'));
        $this->assertTrue($admin->hasPermission('patients.notes.manage'));
    }

    public function test_staff_permission_scope(): void
    {
        $staff = $this->userWithRole('staff');

        $this->assertTrue($staff->hasPermission('attendance.self.clock'));
        $this->assertFalse($staff->hasPermission('finance.cash.close'));
        $this->assertFalse($staff->hasPermission('appointments.create'));
    }

    public function test_finance_access_is_admin_only(): void
    {
        // D-049: finansal işlemler yalnızca admin rollerinde.
        $manager = $this->userWithRole('finance_manager');
        $cashier = $this->userWithRole('cashier');
        $admin = $this->userWithRole('business_admin');

        $this->assertFalse($manager->hasPermission('finance.expenses.manage'));
        $this->assertFalse($manager->hasPermission('finance.cash.approve'));
        $this->assertFalse($manager->hasPermission('patients.finance.view'));

        $this->assertFalse($cashier->hasPermission('finance.payments.create'));
        $this->assertFalse($cashier->hasPermission('finance.cash.view'));

        $this->assertTrue($admin->hasPermission('finance.expenses.manage'));
        $this->assertTrue($admin->hasPermission('finance.cash.approve'));
        $this->assertTrue($admin->hasPermission('finance.payments.create'));
        $this->assertTrue($admin->hasPermission('patients.finance.view'));
    }
}
