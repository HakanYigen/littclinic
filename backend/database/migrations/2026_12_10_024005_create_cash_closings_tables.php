<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_id')->constrained('cash_registers')->restrictOnDelete();
            $table->date('closing_date');
            $table->decimal('expected_cash', 15, 2);
            $table->decimal('counted_cash', 15, 2);
            $table->decimal('cash_difference', 15, 2);
            $table->decimal('pos_total', 15, 2)->default(0);
            $table->decimal('transfer_total', 15, 2)->default(0);
            $table->decimal('other_total', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('closed'); // closed|approved|rejected
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['cash_register_id', 'closing_date']);
        });

        Schema::create('cash_closing_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_closing_id')->constrained('cash_closings')->cascadeOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->decimal('expected_amount', 15, 2)->default(0);
            $table->decimal('counted_amount', 15, 2)->default(0);
            $table->decimal('difference', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('cash_closing_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_closing_id')->constrained('cash_closings')->cascadeOnDelete();
            $table->foreignId('approved_by')->constrained('users')->cascadeOnDelete();
            $table->string('decision', 20); // approved|rejected
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_closing_approvals');
        Schema::dropIfExists('cash_closing_details');
        Schema::dropIfExists('cash_closings');
    }
};
