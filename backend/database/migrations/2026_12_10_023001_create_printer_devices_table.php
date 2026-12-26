<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printer_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('code', 60)->unique();
            $table->string('driver', 20)->default('epl2');
            $table->string('queue_name', 160)->nullable();
            // Cihaz bazlı kimlik: agent token'ı yalnızca bir kez gösterilir,
            // veritabanında SHA-256 özeti saklanır.
            $table->string('agent_token_hash', 64)->nullable()->index();
            $table->boolean('is_online')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('dpi')->default(203);
            $table->unsignedSmallInteger('label_width_mm')->default(25);
            $table->unsignedSmallInteger('label_length_mm')->default(50);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printer_devices');
    }
};
