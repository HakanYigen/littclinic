<?php

namespace Tests;

use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    /**
     * Rol seed'i + role bağlı kullanıcı üretir (Sanctum ile oturum açar).
     */
    protected function actingAsRole(string $slug): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('slug', $slug)->firstOrFail());

        Sanctum::actingAs($user);

        return $user;
    }
}
