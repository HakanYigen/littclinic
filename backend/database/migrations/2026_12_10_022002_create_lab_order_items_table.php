<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lab_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_order_id')->constrained('lab_orders')->cascadeOnDelete();
            $table->foreignId('laboratory_test_id')->constrained('laboratory_tests')->restrictOnDelete();
            $table->string('status', 20)->default('pending'); // pending|collected|cancelled
            $table->text('notes')->nullable();
            $table->unique(['lab_order_id', 'laboratory_test_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_order_items');
    }
};
