<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Varsayılan POS şirket adları: "A Şirketi" → "DD POS", "B Şirketi" → "CHD POS".
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('companies')->where('legal_name', 'A Şirketi')->update(['legal_name' => 'DD POS', 'updated_at' => now()]);
        DB::table('companies')->where('legal_name', 'B Şirketi')->update(['legal_name' => 'CHD POS', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('companies')->where('legal_name', 'DD POS')->update(['legal_name' => 'A Şirketi', 'updated_at' => now()]);
        DB::table('companies')->where('legal_name', 'CHD POS')->update(['legal_name' => 'B Şirketi', 'updated_at' => now()]);
    }
};
