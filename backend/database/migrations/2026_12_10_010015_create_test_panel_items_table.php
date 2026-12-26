<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_panel_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_panel_id')->constrained('test_panels')->cascadeOnDelete();
            $table->foreignId('laboratory_test_id')->constrained('laboratory_tests')->cascadeOnDelete();
            $table->unique(['test_panel_id', 'laboratory_test_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_panel_items');
    }
};
