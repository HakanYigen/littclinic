<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->string('channel', 20)->default('sms'); // sms|whatsapp
            $table->dateTime('send_at');
            $table->string('status', 20)->default('pending'); // pending|sent|cancelled|failed
            $table->timestamp('sent_at')->nullable();
            $table->string('error', 255)->nullable();
            // Mükerrer gönderim koruması: aynı bağlam+randevu+alıcı tek anahtar
            $table->string('dedup_key', 160)->nullable()->unique();
            $table->timestamps();

            $table->index(['appointment_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_reminders');
    }
};
