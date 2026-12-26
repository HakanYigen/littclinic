<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduling_conflicts', function (Blueprint $table) {
            $table->id();
            $table->string('resource_type', 40); // employee|driver|vehicle
            $table->unsignedBigInteger('resource_id');
            $table->foreignId('existing_appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('proposed_appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->string('conflict_type', 40)->default('overlap');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('resolved')->default(false);
            $table->timestamps();

            $table->index(['resource_type', 'resource_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduling_conflicts');
    }
};
