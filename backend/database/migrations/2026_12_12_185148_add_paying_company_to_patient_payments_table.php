<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('patient_payments', function (Blueprint $table) {
            $table->foreignId('paying_company_id')
                ->nullable()
                ->after('payment_method_id')
                ->constrained('companies')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patient_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paying_company_id');
        });
    }
};
