<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('specimen_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('specimen_id')->constrained('lab_specimens')->cascadeOnDelete();
            $table->string('barcode_value', 60)->unique();
            $table->string('symbology', 20)->default('code128');
            $table->timestamp('issued_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('specimen_barcodes');
    }
};
