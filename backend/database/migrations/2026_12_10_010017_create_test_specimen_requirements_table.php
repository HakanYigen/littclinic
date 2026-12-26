<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_specimen_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laboratory_test_id')->constrained('laboratory_tests')->cascadeOnDelete();
            $table->foreignId('specimen_type_id')->constrained('specimen_types')->cascadeOnDelete();
            $table->boolean('is_required')->default(true);
            $table->text('notes')->nullable();
            // MySQL 64 karakter sınırı: kısa indeks adı açıkça verilir.
            $table->unique(['laboratory_test_id', 'specimen_type_id'], 'test_specimen_req_test_type_unique');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_specimen_requirements');
    }
};
