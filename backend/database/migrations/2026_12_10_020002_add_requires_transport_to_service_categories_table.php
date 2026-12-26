<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            // Bu kategorideki hizmetler evde veriliyorsa randevu ulaşım gerektirir
            $table->boolean('requires_transport')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropColumn('requires_transport');
        });
    }
};
