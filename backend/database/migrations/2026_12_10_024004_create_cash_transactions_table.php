<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_id')->constrained('cash_registers')->restrictOnDelete();
            $table->string('transaction_type', 40); // patient_payment|supplier_payment|expense|transfer_in|transfer_out|correction
            $table->string('direction', 3); // in|out
            $table->decimal('amount', 15, 2);
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            // Fiziksel nakit etkisi (POS/havale = false)
            $table->boolean('affects_physical_cash')->default(true);
            $table->nullableMorphs('reference');
            $table->foreignId('related_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('description', 255);
            // Personel renk şeridi için işlem anındaki snapshot
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_display_name', 120)->nullable();
            $table->string('actor_display_color', 9)->nullable();
            $table->dateTime('occurred_at');
            $table->foreignId('reversal_of_id')->nullable()->constrained('cash_transactions')->nullOnDelete();
            $table->string('transfer_group', 40)->nullable();
            $table->foreignId('cash_closing_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['cash_register_id', 'occurred_at']);
            $table->index('transaction_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_transactions');
    }
};
