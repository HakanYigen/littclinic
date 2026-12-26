<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_invoice_records', function (Blueprint $table) {
            $table->id();
            $table->morphs('invoiceable'); // patient_invoice | supplier_invoice
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('invoice_no', 60)->nullable();
            $table->date('invoice_date')->nullable();
            $table->string('status', 20)->default('pending'); // pending|issued|none
            $table->string('file_path', 500)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_invoice_records');
    }
};
