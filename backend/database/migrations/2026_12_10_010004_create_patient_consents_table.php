<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('consent_type', 60); // kvkk|sms|whatsapp|data_sharing
            $table->string('status', 20)->default('granted'); // granted|revoked
            $table->timestamp('captured_at')->nullable();
            $table->string('source', 40)->nullable(); // staff|form|paper|web
            $table->string('policy_version', 40)->nullable();
            $table->json('evidence')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_consents');
    }
};
