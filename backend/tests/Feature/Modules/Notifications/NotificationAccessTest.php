<?php

namespace Tests\Feature\Modules\Notifications;

use App\Modules\Users\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bildirimler (gönderim geçmişi, şablonlar, sağlayıcı durumu, test SMS)
 * yalnızca yönetici rollerinin erişimindedir; resepsiyon/personel göremez.
 */
class NotificationAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_reception_role_does_not_have_notification_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $reception = Role::query()->where('slug', 'reception')->firstOrFail();
        $this->assertFalse($reception->permissions()->where('name', 'notifications.logs.view')->exists());
        $this->assertFalse($reception->permissions()->where('name', 'notifications.templates.manage')->exists());

        $staff = Role::query()->where('slug', 'staff')->firstOrFail();
        $this->assertFalse($staff->permissions()->where('name', 'notifications.logs.view')->exists());

        foreach (['super_admin', 'business_admin'] as $adminRole) {
            $role = Role::query()->where('slug', $adminRole)->firstOrFail();
            $this->assertTrue($role->permissions()->where('name', 'notifications.logs.view')->exists());
            $this->assertTrue($role->permissions()->where('name', 'notifications.templates.manage')->exists());
        }
    }

    public function test_reception_user_me_permissions_and_notification_endpoints_are_denied(): void
    {
        $this->actingAsRole('reception');

        $permissions = $this->getJson('/api/v1/me')->assertOk()->json('permissions');
        $this->assertNotContains('notifications.logs.view', $permissions);
        $this->assertNotContains('notifications.templates.manage', $permissions);

        $this->getJson('/api/v1/notifications/logs')->assertForbidden();
        $this->getJson('/api/v1/notifications/status')->assertForbidden();
        $this->getJson('/api/v1/notifications/templates')->assertForbidden();
        $this->postJson('/api/v1/notifications/test', ['phone' => '+905321234567'])->assertForbidden();

        // Resepsiyonun diğer sayfa izinleri korunur
        $this->getJson('/api/v1/patients')->assertOk();
    }

    public function test_business_admin_can_access_notifications(): void
    {
        $this->actingAsRole('business_admin');

        $permissions = $this->getJson('/api/v1/me')->assertOk()->json('permissions');
        $this->assertContains('notifications.logs.view', $permissions);
        $this->assertContains('notifications.templates.manage', $permissions);

        $this->getJson('/api/v1/notifications/logs')->assertOk();
        $this->getJson('/api/v1/notifications/status')->assertOk();
        $this->getJson('/api/v1/notifications/templates')->assertOk();
    }
}
