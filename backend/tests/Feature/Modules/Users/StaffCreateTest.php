<?php

namespace Tests\Feature\Modules\Users;

use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Personel ekleme: personel kaydı + panel hesabı eşleşerek oluşturulur.
 */
class StaffCreateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Yeni Personel',
            'job_title' => 'Fizyoterapist',
            'specialty' => 'Ortopedik',
            'employee_no' => 'EMP-YENI-1',
            'hire_date' => '2026-12-01',
            'default_duration_minutes' => 40,
            'account_mode' => 'new',
            'email' => 'yeni.personel@littclinic.example',
            'password' => 'GucluSifre123',
            'password_confirmation' => 'GucluSifre123',
            'roles' => ['staff'],
        ], $overrides);
    }

    public function test_admin_creates_staff_with_new_panel_account(): void
    {
        $admin = $this->actingAsRole('business_admin');

        $response = $this->postJson('/api/v1/employees', $this->payload())
            ->assertCreated()
            ->assertJsonPath('message', 'Personel ve panel hesabı oluşturuldu.')
            ->assertJsonPath('data.name', 'Yeni Personel')
            ->assertJsonPath('data.user.email', 'yeni.personel@littclinic.example');

        $employee = Employee::query()->with('user')->findOrFail($response->json('data.id'));
        $user = $employee->user;

        $this->assertNotNull($user);
        $this->assertTrue($user->is_active);
        $this->assertSame('yeni.personel@littclinic.example', $user->email);
        $this->assertTrue(Hash::check('GucluSifre123', $user->password));
        $this->assertTrue($user->hasRole('staff'));
        $this->assertSame('Fizyoterapist', $employee->job_title);
        $this->assertSame(40, $employee->default_duration_minutes);
        $this->assertNull($employee->hourly_rate);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reports.staff.create',
            'subject_id' => $employee->id,
            'actor_id' => $admin->id,
        ]);

        // Yeni hesap kullanıcı listesinde personeline bağlı görünür.
        $this->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonFragment(['email' => 'yeni.personel@littclinic.example']);

        // Personel listesi bağlı panel hesabını gösterir; işletme yöneticisi ücret alanını görmez.
        $listed = collect($this->getJson('/api/v1/reports/staff')->assertOk()->json('data'))
            ->firstWhere('id', $employee->id);
        $this->assertSame('yeni.personel@littclinic.example', $listed['account']['email']);
        $this->assertArrayNotHasKey('hourly_rate', $listed);
    }

    public function test_super_admin_sets_hourly_rate_and_links_existing_user(): void
    {
        $this->actingAsRole('super_admin');

        $user = User::factory()->create(['name' => 'Mevcut Kullanıcı', 'is_active' => true]);

        $response = $this->postJson('/api/v1/employees', [
            'job_title' => 'Diyetisyen',
            'account_mode' => 'existing',
            'user_id' => $user->id,
            'hourly_rate' => 320.5,
        ])->assertCreated()
            ->assertJsonPath('message', 'Personel, mevcut kullanıcıya bağlandı.')
            ->assertJsonPath('data.name', 'Mevcut Kullanıcı');

        $employee = Employee::query()->findOrFail($response->json('data.id'));
        $this->assertSame($user->id, $employee->user_id);
        $this->assertSame('320.50', $employee->hourly_rate);

        // Aynı kullanıcı ikinci bir personel kaydına bağlanamaz.
        $this->postJson('/api/v1/employees', [
            'job_title' => 'İkinci Kayıt',
            'account_mode' => 'existing',
            'user_id' => $user->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('user_id');

        $index = $this->getJson('/api/v1/reports/staff')->assertOk()->json();

        // Kullanıcı artık "bağlanabilir kullanıcılar" listesinde yok.
        $this->assertNotContains($user->id, collect($index['available_users'])->pluck('user_id'));

        $listed = collect($index['data'])->firstWhere('id', $employee->id);
        $this->assertSame('320.50', $listed['hourly_rate']);
    }

    public function test_business_admin_cannot_set_hourly_rate_or_assign_super_admin(): void
    {
        $this->actingAsRole('business_admin');

        $this->postJson('/api/v1/employees', $this->payload(['hourly_rate' => 250]))->assertForbidden();
        $this->postJson('/api/v1/employees', $this->payload(['roles' => ['super_admin']]))->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'yeni.personel@littclinic.example']);

        // Rol listesinde super_admin görünmez.
        $payload = $this->getJson('/api/v1/reports/staff')->assertOk()->json();
        $this->assertNotContains('super_admin', collect($payload['available_roles'])->pluck('slug'));
    }

    public function test_validation_messages_for_new_account_and_existing_user(): void
    {
        $this->actingAsRole('business_admin');

        $this->postJson('/api/v1/employees', ['account_mode' => 'new'])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'roles']);

        $this->postJson('/api/v1/employees', [
            'name' => 'Deneme',
            'account_mode' => 'existing',
        ])->assertUnprocessable()->assertJsonValidationErrors('user_id');

        $this->postJson('/api/v1/employees', $this->payload([
            'password' => 'kisa',
            'password_confirmation' => 'farkli',
        ]))->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_reception_cannot_create_staff(): void
    {
        $this->actingAsRole('reception');

        $this->postJson('/api/v1/employees', $this->payload())->assertForbidden();
    }

    public function test_orphan_employee_is_linked_to_matching_base44_user(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create(['email' => 'base44-abc123@littclinic.local']);
        $employee = Employee::factory()->create(['user_id' => null, 'employee_no' => 'B44-abc123']);

        $migration = require database_path('migrations/2026_12_25_000007_link_orphan_employees_to_users.php');
        $migration->up();

        $this->assertSame($user->id, $employee->fresh()->user_id);
    }
}
