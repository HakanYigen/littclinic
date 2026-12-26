<?php

namespace Database\Seeders;

use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * İlk kurulum admin hesabı.
 * Güvenlik kuralı: varsayılan parola bırakılmaz. Env'de LITTCLINIC_ADMIN_PASSWORD
 * tanımlı değilse rastgele parola üretilir ve yalnızca konsola yazılır.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = strtolower((string) env('LITTCLINIC_ADMIN_EMAIL', 'admin@littclinic.local'));
        $password = (string) env('LITTCLINIC_ADMIN_PASSWORD', '');

        if ($password === '') {
            $password = Str::random(16);
            $this->command->warn('LITTCLINIC_ADMIN_PASSWORD tanımlı değil; rastgele parola üretildi: '.$password);
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => (string) env('LITTCLINIC_ADMIN_NAME', 'LittClinic Admin'),
                'password' => Hash::make($password),
                'is_active' => true,
            ],
        );

        if (! $user->display_color) {
            $user->assignDisplayColor()->save();
        }

        $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $user->roles()->syncWithoutDetaching([$adminRole->id]);

        $this->command->info("Admin hesabı hazır: {$email}");
    }
}
