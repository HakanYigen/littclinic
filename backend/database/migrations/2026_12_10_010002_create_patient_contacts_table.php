<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('relation', 40)->default('self');
            $table->string('name', 120);
            $table->string('phone', 30);
            $table->string('email', 160)->nullable();
            $table->boolean('sms_consent')->default(false);
            $table->boolean('whatsapp_consent')->default(false);
            $table->timestamp('consent_at')->nullable();
            $table->string('consent_source', 40)->nullable();
            $table->boolean('is_active')->default(true);
            // 1 = birincil, NULL = değil. unique(patient_id, is_primary) sayesinde
            // veritabanı seviyesinde hasta başına en fazla bir birincil kayıt olur
            // (MySQL ve SQLite NULL'ları benzersizlik saymaz).
            $table->unsignedTinyInteger('is_primary')->nullable();
            $table->unique(['patient_id', 'is_primary']);
            $table->timestamps();

            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_contacts');
    }
};
