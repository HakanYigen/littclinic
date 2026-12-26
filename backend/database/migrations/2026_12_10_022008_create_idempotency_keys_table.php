<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kritik POST işlemlerinde idempotency (şartname: mükerrer API isteği
        // mükerrer kayıt oluşturmamalı).
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('key', 120);
            $table->string('endpoint', 255);
            $table->unsignedSmallInteger('response_code');
            $table->json('response_body')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
