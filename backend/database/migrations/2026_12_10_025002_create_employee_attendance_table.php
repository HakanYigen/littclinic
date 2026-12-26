<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('employee_shift_id')->nullable()->constrained('employee_shifts')->nullOnDelete();
            $table->dateTime('clock_in_at');
            $table->dateTime('clock_out_at')->nullable();
            $table->foreignId('clock_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('clock_out_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('open'); // open|completed|corrected
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'clock_in_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_attendance');
    }
};
