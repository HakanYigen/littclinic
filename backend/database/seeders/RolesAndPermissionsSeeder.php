<?php

namespace Database\Seeders;

use App\Modules\Users\Models\Permission;
use App\Modules\Users\Models\Role;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // 1) İzin kataloğu
        $catalog = config('permissions.catalog', []);
        $permissionsByName = [];

        foreach ($catalog as $group) {
            foreach ($group as $name => $description) {
                $permissionsByName[$name] = Permission::query()->updateOrCreate(
                    ['name' => $name],
                    ['description' => $description],
                );
            }
        }

        // 2) Roller ve eşleme
        $roleDefinitions = config('permissions.roles', []);
        $roleNames = [
            'super_admin' => 'Super Admin',
            'business_admin' => 'İşletme Yöneticisi',
            'reception' => 'Resepsiyon',
            'phlebotomist' => 'Kan Alma Personeli',
            'cashier' => 'Kasa Personeli',
            'finance_manager' => 'Finans Yöneticisi',
            'staff' => 'Personel',
            'content_manager' => 'İçerik Yöneticisi',
        ];

        foreach ($roleDefinitions as $slug => $permissionNames) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $roleNames[$slug] ?? $slug,
                    'is_system' => true,
                ],
            );

            if ($permissionNames === ['*']) {
                $ids = collect($permissionsByName)->pluck('id');
            } else {
                $ids = collect($permissionNames)
                    ->map(fn (string $name) => $permissionsByName[$name]->id ?? null)
                    ->filter();
            }

            $role->permissions()->sync($ids);
        }
    }
}
