<?php

namespace Database\Seeders;

use App\Shared\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Güvenli temel işletme ayarları (şartname 13: seed yalnızca roller, izinler
 * ve güvenli temel ayarlar içindir).
 */
class SchedulingSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'scheduling.business_hours.start' => '08:00',
            'scheduling.business_hours.end' => '18:00',
            'scheduling.slot_step_minutes' => 15,
            'transport.default_travel_minutes' => 30,
            'transport.buffer_minutes' => 10,
            'appointments.cancel_reason_required' => false,
            'appointments.default_duration_minutes' => 30,
            'notifications.reminder_hours_before' => '24,2',
        ];

        foreach ($defaults as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
