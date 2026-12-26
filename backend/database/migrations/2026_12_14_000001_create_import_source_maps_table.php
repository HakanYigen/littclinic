<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dış sistemden (Base44) aktarılan kayıtların kaynak kimliği ile yeni
        // sistemdeki kimliği arasındaki eşleme. Aktarım komutu tekrar
        // çalıştırıldığında mükerrer kayıt oluşmasını engeller.
        Schema::create('import_source_maps', function (Blueprint $table) {
            $table->id();
            $table->string('source', 30);
            $table->string('entity', 30);
            $table->string('source_id', 64);
            $table->unsignedBigInteger('target_id');
            $table->timestamps();

            $table->unique(['source', 'entity', 'source_id']);
            $table->index(['source', 'entity', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_source_maps');
    }
};
