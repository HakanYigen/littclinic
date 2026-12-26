<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_reminders', function (Blueprint $table) {
            $table->id();
            // Hatırlatıcının gösterileceği panel kullanıcısı (alıcı)
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // Hatırlatıcıyı oluşturan kullanıcı
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            // Zamanı gelince hedef kullanıcıya ekranda bildirim olarak gösterilir
            $table->dateTime('remind_at');
            $table->dateTime('dismissed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'dismissed_at', 'remind_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_reminders');
    }
};
