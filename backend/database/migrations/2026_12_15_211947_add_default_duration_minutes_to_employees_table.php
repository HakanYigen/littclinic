<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Hizmet seçilmediğinde randevu süresi bu değerden alınır (dk).
            $table->unsignedSmallInteger('default_duration_minutes')->nullable()->after('specialty');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('default_duration_minutes');
        });
    }
};
