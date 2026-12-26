<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_job_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('print_job_id')->constrained('print_jobs')->cascadeOnDelete();
            $table->foreignId('printer_device_id')->nullable()->constrained('printer_devices')->nullOnDelete();
            $table->string('status', 20); // success|failed
            $table->string('error', 500)->nullable();
            $table->string('agent_version', 40)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('print_job_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_job_attempts');
    }
};
