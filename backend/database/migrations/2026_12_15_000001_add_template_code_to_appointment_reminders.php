<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_reminders', function (Blueprint $table) {
            // appointment_reminder | appointment_confirmation
            $table->string('template_code', 60)->default('appointment_reminder')->after('channel');
        });

        $now = now();

        DB::table('notification_templates')->insertOrIgnore([
            'code' => 'appointment_confirmation',
            'channel' => 'sms',
            'name' => 'Randevu onayı (SMS)',
            'body' => 'Sayin {patient_name}, {appointment_date} saat {appointment_time} randevunuz olusturuldu. {clinic_name}',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Eski tek aralık ayarı (24 saat) yeni planla (24 + 2 saat) değiştirilir.
        $setting = DB::table('settings')->where('key', 'notifications.reminder_hours_before')->first();

        if ($setting !== null && (int) json_decode((string) $setting->value, true) === 24) {
            DB::table('settings')->where('key', 'notifications.reminder_hours_before')->update([
                'value' => json_encode('24,2'),
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('notification_templates')
            ->where('code', 'appointment_confirmation')
            ->where('channel', 'sms')
            ->delete();

        Schema::table('appointment_reminders', function (Blueprint $table) {
            $table->dropColumn('template_code');
        });
    }
};
