<?php

namespace Database\Seeders;

use App\Modules\Notifications\Models\NotificationChannel;
use App\Modules\Notifications\Models\NotificationTemplate;
use Illuminate\Database\Seeder;

/**
 * Bildirim kanalları ve varsayılan şablonlar.
 * Şablonlarda sağlık/tahlil bilgisi YOKTUR; yalnızca allowlist değişkenleri.
 */
class NotificationsDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['code' => 'sms', 'name' => 'SMS'],
            ['code' => 'whatsapp', 'name' => 'WhatsApp'],
        ] as $channel) {
            NotificationChannel::query()->firstOrCreate(['code' => $channel['code']], $channel + ['is_active' => true]);
        }

        NotificationTemplate::query()->firstOrCreate(
            ['code' => 'appointment_reminder', 'channel' => 'sms'],
            [
                'name' => 'Randevu hatırlatması (SMS)',
                'body' => 'Sayin {patient_name}, {appointment_date} saat {appointment_time} randevunuz bulunmaktadir. {clinic_name}',
                'is_active' => true,
            ],
        );

        NotificationTemplate::query()->firstOrCreate(
            ['code' => 'appointment_reminder', 'channel' => 'whatsapp'],
            [
                'name' => 'Randevu hatırlatması (WhatsApp)',
                'body' => 'Sayin {patient_name}, {appointment_date} saat {appointment_time} randevunuz bulunmaktadir. {clinic_name}',
                'is_active' => true,
            ],
        );

        NotificationTemplate::query()->firstOrCreate(
            ['code' => 'appointment_confirmation', 'channel' => 'sms'],
            [
                'name' => 'Randevu onayı (SMS)',
                'body' => 'Sayin {patient_name}, {appointment_date} saat {appointment_time} randevunuz olusturuldu. {clinic_name}',
                'is_active' => true,
            ],
        );
    }
}
