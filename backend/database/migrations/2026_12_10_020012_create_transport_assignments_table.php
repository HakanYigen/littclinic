<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->dateTime('pickup_at')->nullable();
            $table->unsignedInteger('travel_minutes')->default(30);
            // wait: sürücü seans boyunca bekler | drop_off: bırakıp ayrılır
            $table->string('wait_policy', 20)->default('drop_off');
            $table->boolean('return_required')->default(false);
            $table->unsignedInteger('return_minutes')->nullable();
            $table->text('pickup_point')->nullable();
            $table->text('dropoff_point')->nullable();
            $table->text('note')->nullable();
            $table->string('status', 20)->default('planned'); // planned|in_progress|completed|cancelled
            $table->timestamps();

            $table->index(['driver_id', 'pickup_at']);
            $table->index('appointment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_assignments');
    }
};
