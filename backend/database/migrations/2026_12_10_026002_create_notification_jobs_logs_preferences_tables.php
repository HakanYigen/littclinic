<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20)->default('sms');
            $table->foreignId('template_id')->nullable()->constrained('notification_templates')->nullOnDelete();
            $table->foreignId('appointment_reminder_id')->nullable()->constrained('appointment_reminders')->nullOnDelete();
            $table->string('recipient_phone', 30);
            $table->string('recipient_name', 120)->nullable();
            // Aynı bağlam + alıcı için tek kayıt: mükerrer gönderimi engeller
            $table->string('dedup_key', 160)->unique();
            $table->json('payload')->nullable();
            $table->text('rendered_body');
            $table->string('status', 20)->default('queued'); // queued|processing|sent|failed|cancelled
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('scheduled_at')->nullable();
            $table->string('provider_message_id', 80)->nullable();
            $table->string('error_code', 60)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_job_id')->constrained('notification_jobs')->cascadeOnDelete();
            $table->string('channel', 20);
            $table->string('provider', 30);
            $table->string('provider_message_id', 80)->nullable()->index();
            // accepted: sağlayıcı kabul etti (202) ≠ teslimat
            $table->string('status', 20); // accepted|delivered|failed|not_configured
            $table->string('error_code', 60)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('channel', 20);
            $table->boolean('opt_in')->default(false);
            $table->string('source', 40)->nullable();
            $table->timestamps();

            $table->unique(['patient_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('notification_jobs');
    }
};
