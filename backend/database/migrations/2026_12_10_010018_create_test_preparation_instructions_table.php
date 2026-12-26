<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_preparation_instructions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laboratory_test_id')->constrained('laboratory_tests')->cascadeOnDelete();
            $table->text('instruction');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_preparation_instructions');
    }
};
