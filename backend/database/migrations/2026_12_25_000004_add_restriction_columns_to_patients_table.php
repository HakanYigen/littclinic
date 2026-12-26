<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "İşlem yapılmayacak" hasta işareti: geçmişte sorun çıkaran hastalar
 * randevu oluşturulurken kırmızı onay uyarısıyla karşılanır (silinmez).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->boolean('is_restricted')->default(false)->after('status');
            $table->string('restriction_reason', 500)->nullable()->after('is_restricted');
            $table->timestamp('restricted_at')->nullable()->after('restriction_reason');
            $table->foreignId('restricted_by')->nullable()->after('restricted_at')->constrained('users')->nullOnDelete();

            $table->index(['status', 'is_restricted']);
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex(['status', 'is_restricted']);
            $table->dropConstrainedForeignId('restricted_by');
            $table->dropColumn(['is_restricted', 'restriction_reason', 'restricted_at']);
        });
    }
};
