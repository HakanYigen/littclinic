<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Eşzamanlı çift rezervasyon önleme: aynı kaynak+gün için yazma
        // işlemleri bu satırı kilitler (SELECT ... FOR UPDATE). SQLite'ta
        // BEGIN IMMEDIATE ile tek yazar serileştirilir.
        Schema::create('resource_locks', function (Blueprint $table) {
            $table->id();
            $table->string('resource_type', 40);
            $table->unsignedBigInteger('resource_id');
            $table->date('lock_date');
            $table->unique(['resource_type', 'resource_id', 'lock_date']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_locks');
    }
};
