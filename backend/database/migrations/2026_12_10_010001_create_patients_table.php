<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('patient_no', 30)->unique()->nullable();
            $table->string('first_name', 120);
            $table->string('last_name', 120);
            $table->date('birth_date')->nullable();
            $table->string('gender', 20)->nullable(); // male|female|other|unspecified
            $table->string('phone_primary', 30)->nullable()->index();
            $table->string('email', 160)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active'); // active|archived
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['first_name', 'last_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
