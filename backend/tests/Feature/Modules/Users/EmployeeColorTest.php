<?php

namespace Tests\Feature\Modules\Users;

use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeColorTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_employees_receive_unique_display_colors(): void
    {
        $this->actingAsRole('business_admin');

        $payload = fn (string $name, string $email) => [
            'name' => $name,
            'account_mode' => 'new',
            'email' => $email,
            'password' => 'Sifre12345',
            'password_confirmation' => 'Sifre12345',
            'roles' => ['staff'],
        ];

        $this->postJson('/api/v1/employees', $payload('Deniz Kaya', 'deniz.kaya@littclinic.example'))->assertCreated();
        $this->postJson('/api/v1/employees', $payload('Selin Demir', 'selin.yildiz@littclinic.example'))->assertCreated();

        $colors = User::query()
            ->whereIn('name', ['Deniz Kaya', 'Selin Demir'])
            ->pluck('display_color');

        $this->assertCount(2, $colors);
        $this->assertNotNull($colors[0]);
        $this->assertNotNull($colors[1]);
        $this->assertNotSame($colors[0], $colors[1]);

        $index = $this->getJson('/api/v1/employees')->assertOk()->json('data');
        $this->assertNotSame($index[0]['color'], $index[1]['color']);
    }

    public function test_user_with_explicit_color_keeps_it(): void
    {
        $user = User::factory()->create(['display_color' => '#EC4899']);

        $this->assertSame('#EC4899', $user->display_color);
    }
}
