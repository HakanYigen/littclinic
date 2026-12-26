<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_reminders', function (Blueprint $table) {
            // Hatırlatmanın hangi numaraya gideceği: gönderim anında izin
            // yeniden kontrol edilir (patient_contacts ile eşleşir).
            $table->string('recipient_phone', 30)->nullable()->after('channel');
            $table->string('recipient_name', 120)->nullable()->after('recipient_phone');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_reminders', function (Blueprint $table) {
            $table->dropColumn(['recipient_phone', 'recipient_name']);
        });
    }
};
