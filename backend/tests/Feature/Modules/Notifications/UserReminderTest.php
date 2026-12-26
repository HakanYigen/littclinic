<?php

namespace Tests\Feature\Modules\Notifications;

use App\Modules\Notifications\Models\UserReminder;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Kişiye özel panel içi hatırlatıcılar: oluşturma, hedef kullanıcıya zamanı
 * gelince "due" olarak dönme, hedefin kapatması ve silme yetkileri.
 */
class UserReminderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: User}
     */
    private function creatorAndTarget(): array
    {
        $creator = $this->actingAsRole('staff');
        $creator->forceFill(['name' => 'Yönetici'])->save();

        $target = User::factory()->create([
            'name' => 'Selin Demir',
            'is_active' => true,
        ]);

        return [$creator, $target];
    }

    public function test_reminder_is_created_and_becomes_due_at_local_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-24 10:00', 'Europe/Istanbul'));

        [$creator, $target] = $this->creatorAndTarget();

        $created = $this->postJson('/api/v1/reminders', [
            'user_id' => $target->id,
            'title' => '2 gün sonra 14:00 seansı var, izinli — hatırlat',
            'remind_at' => '2026-12-26T14:00',
        ])->assertCreated()
            ->assertJsonPath('data.user_id', $target->id)
            ->assertJsonPath('data.target_name', 'Selin Demir')
            ->assertJsonPath('data.creator_name', 'Yönetici')
            ->assertJsonPath('data.title', '2 gün sonra 14:00 seansı var, izinli — hatırlat')
            ->json('data');

        // 14:00 Europe/Istanbul = 11:00 UTC olarak saklanır
        $this->assertDatabaseHas('user_reminders', [
            'id' => $created['id'],
            'user_id' => $target->id,
            'created_by' => $creator->id,
            'remind_at' => '2026-12-26 11:00:00',
            'dismissed_at' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reminder.create']);

        // Oluşturan kişi listesinde görür; hedef kullanıcıda henüz "due" değil
        $creatorView = $this->getJson('/api/v1/reminders')->assertOk()->json('data');
        $this->assertCount(1, $creatorView['created']);
        $this->assertFalse($creatorView['created'][0]['is_due']);
        $this->assertCount(0, $creatorView['due']);
        $this->assertContains($target->id, array_column($creatorView['users'], 'id'));

        // Pasif kullanıcılar hedef listesinde yer almaz
        $inactive = User::factory()->create(['name' => 'Pasif Kullanıcı', 'is_active' => false]);
        $this->assertNotContains($inactive->id, array_column($this->getJson('/api/v1/reminders')->json('data.users'), 'id'));

        // Hedef kullanıcı: 24 Aralık'ta henüz yaklaşanlarda
        Sanctum::actingAs($target);
        $this->getJson('/api/v1/reminders')
            ->assertOk()
            ->assertJsonCount(0, 'data.due')
            ->assertJsonCount(1, 'data.upcoming')
            ->assertJsonPath('data.upcoming.0.id', $created['id'])
            ->assertJsonPath('data.upcoming.0.creator_name', 'Yönetici');

        // 26 Aralık 14:00 (Europe/Istanbul) → artık "due"
        $this->travelTo(CarbonImmutable::parse('2026-12-26 14:00', 'Europe/Istanbul'));

        $this->getJson('/api/v1/reminders')
            ->assertOk()
            ->assertJsonCount(1, 'data.due')
            ->assertJsonCount(0, 'data.upcoming')
            ->assertJsonPath('data.due.0.id', $created['id'])
            ->assertJsonPath('data.due.0.is_due', true);

        // Oluşturan kişi hedef değilse, hatırlatıcının zamanı gelse bile
        // kendi ekranında bildirim (due) olarak görünmez.
        Sanctum::actingAs($creator);
        $this->getJson('/api/v1/reminders')
            ->assertOk()
            ->assertJsonCount(0, 'data.due')
            ->assertJsonCount(0, 'data.upcoming')
            ->assertJsonCount(1, 'data.created')
            ->assertJsonPath('data.created.0.is_due', true);
    }

    public function test_only_target_user_can_dismiss_reminder(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-26 13:00', 'Europe/Istanbul'));

        [$creator, $target] = $this->creatorAndTarget();

        $id = $this->postJson('/api/v1/reminders', [
            'user_id' => $target->id,
            'title' => 'Hatırlatma',
            'remind_at' => '2026-12-26T14:00',
        ])->assertCreated()->json('data.id');

        $this->travelTo(CarbonImmutable::parse('2026-12-26 14:00', 'Europe/Istanbul'));

        // Oluşturan kişi hedef değilse kapatamaz
        $this->postJson("/api/v1/reminders/{$id}/dismiss")->assertForbidden();

        // Hedef kullanıcı kapatır
        Sanctum::actingAs($target);
        $this->postJson("/api/v1/reminders/{$id}/dismiss")
            ->assertOk()
            ->assertJsonPath('data.id', $id);

        $this->assertNotNull(UserReminder::query()->findOrFail($id)->dismissed_at);

        $this->getJson('/api/v1/reminders')
            ->assertOk()
            ->assertJsonCount(0, 'data.due')
            ->assertJsonCount(0, 'data.upcoming');

        // Oluşturan kişinin listesinden de düşer
        Sanctum::actingAs($creator);
        $this->getJson('/api/v1/reminders')
            ->assertOk()
            ->assertJsonCount(0, 'data.created');
    }

    public function test_validation_rejects_inactive_user_and_missing_fields(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-24 10:00', 'Europe/Istanbul'));

        $this->actingAsRole('staff');
        $inactive = User::factory()->create(['is_active' => false]);

        $this->postJson('/api/v1/reminders', [
            'user_id' => $inactive->id,
            'title' => '',
            'remind_at' => 'geçersiz-tarih',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'title', 'remind_at']);

        $this->postJson('/api/v1/reminders', [
            'user_id' => 999999,
            'title' => 'Test',
            'remind_at' => '2026-12-26T14:00',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');

        $this->assertDatabaseCount('user_reminders', 0);
    }

    public function test_reminder_must_be_scheduled_in_the_future(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-24 14:00', 'Europe/Istanbul'));

        [, $target] = $this->creatorAndTarget();

        foreach (['2026-12-24T13:59', '2026-12-24T14:00', '2026-12-20T09:00'] as $past) {
            $this->postJson('/api/v1/reminders', [
                'user_id' => $target->id,
                'title' => 'Geçmiş zaman',
                'remind_at' => $past,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('remind_at');
        }

        $this->assertDatabaseCount('user_reminders', 0);

        // Bir dakika sonrası kabul edilir
        $this->postJson('/api/v1/reminders', [
            'user_id' => $target->id,
            'title' => 'Gelecek zaman',
            'remind_at' => '2026-12-24T14:01',
        ])->assertCreated();

        $this->assertDatabaseCount('user_reminders', 1);
    }

    public function test_creator_does_not_see_due_reminder_targeted_at_another_user(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-24 13:00', 'Europe/Istanbul'));

        [$creator, $target] = $this->creatorAndTarget();

        $id = $this->postJson('/api/v1/reminders', [
            'user_id' => $target->id,
            'title' => 'Yarın 14:00 seansı var, izinli',
            'remind_at' => '2026-12-24T14:00',
        ])->assertCreated()->json('data.id');

        // Zamanı geldikten sonra: yalnızca hedef kullanıcıda due
        $this->travelTo(CarbonImmutable::parse('2026-12-24 14:05', 'Europe/Istanbul'));

        $this->getJson('/api/v1/reminders')
            ->assertOk()
            ->assertJsonCount(0, 'data.due')
            ->assertJsonCount(0, 'data.upcoming');

        Sanctum::actingAs($target);
        $this->getJson('/api/v1/reminders')
            ->assertOk()
            ->assertJsonCount(1, 'data.due')
            ->assertJsonCount(0, 'data.upcoming')
            ->assertJsonPath('data.due.0.id', $id)
            ->assertJsonPath('data.due.0.title', 'Yarın 14:00 seansı var, izinli');
    }

    public function test_delete_allowed_for_creator_or_target_only(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-24 10:00', 'Europe/Istanbul'));

        [$creator, $target] = $this->creatorAndTarget();
        $other = User::factory()->create(['is_active' => true]);

        $firstId = $this->postJson('/api/v1/reminders', [
            'user_id' => $target->id,
            'title' => 'Birinci',
            'remind_at' => '2026-12-26T14:00',
        ])->assertCreated()->json('data.id');

        $secondId = $this->postJson('/api/v1/reminders', [
            'user_id' => $target->id,
            'title' => 'İkinci',
            'remind_at' => '2026-12-27T09:00',
        ])->assertCreated()->json('data.id');

        // İlgisiz kullanıcı silemez
        Sanctum::actingAs($other);
        $this->deleteJson("/api/v1/reminders/{$firstId}")->assertForbidden();

        // Hedef kullanıcı silebilir
        Sanctum::actingAs($target);
        $this->deleteJson("/api/v1/reminders/{$firstId}")->assertOk();

        // Oluşturan kişi silebilir
        Sanctum::actingAs($creator);
        $this->deleteJson("/api/v1/reminders/{$secondId}")->assertOk();

        $this->assertDatabaseCount('user_reminders', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reminder.delete']);
    }

    public function test_reminders_require_authentication(): void
    {
        $this->getJson('/api/v1/reminders')->assertUnauthorized();
    }
}
