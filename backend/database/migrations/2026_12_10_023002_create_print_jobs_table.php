<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printer_device_id')->nullable()->constrained('printer_devices')->nullOnDelete();
            $table->foreignId('specimen_id')->nullable()->constrained('lab_specimens')->nullOnDelete();
            $table->string('print_type', 30)->default('specimen_label'); // specimen_label|test
            $table->string('status', 20)->default('queued'); // queued|claimed|printed|failed|cancelled
            // EPL2 komutları SUNUCUDA üretilir; kullanıcı girdisi raw komut olarak çalıştırılmaz.
            $table->text('payload');
            $table->string('barcode_value', 60)->nullable();
            $table->unsignedSmallInteger('attempts_count')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['printer_device_id', 'status']);
            $table->index('specimen_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_jobs');
    }
};
