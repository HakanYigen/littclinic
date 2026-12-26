<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed politikası: roller, izinler, güvenli temel ayarlar ve standart
     * laboratuvar kataloğu (tıbbi referans verisi) yüklenir.
     * Gerçek hasta/finans verisi SEED EDİLMEZ.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            AdminUserSeeder::class,
            SchedulingSettingsSeeder::class,
            FinanceDefaultsSeeder::class,
            NotificationsDefaultsSeeder::class,
            LaboratoryCatalogSeeder::class,
            CmsCinematicContentSeeder::class,
        ]);
    }
}
