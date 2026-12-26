<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_cancellations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at');
            $table->string('reason', 60)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['appointment_id', 'cancelled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_cancellations');
    }
};
