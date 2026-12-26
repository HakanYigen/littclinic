<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Çalışma günleri: [1..7] (1=Pazartesi) JSON; boşsa işletme varsayılanı
            $table->json('work_days')->nullable()->after('is_active');
            $table->time('work_start')->nullable()->after('work_days');
            $table->time('work_end')->nullable()->after('work_start');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['work_days', 'work_start', 'work_end']);
        });
    }
};
