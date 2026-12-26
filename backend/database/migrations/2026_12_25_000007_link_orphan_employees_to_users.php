<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eski Base44 aktarımından kalan, panel hesabına bağlanmamış personel
 * kayıtlarını aynı Base44 kimliğine sahip kullanıcı hesabıyla eşleştirir
 * (örn. personel_no `B44-abc123` ↔ e-posta `base44-abc123@littclinic.local`).
 * Yalnızca tek anlamlı eşleşme varsa ve kullanıcı başka bir personel
 * kaydına bağlı değilse uygulanır.
 */
return new class extends Migration
{
    public function up(): void
    {
        $employees = DB::table('employees')
            ->whereNull('user_id')
            ->whereNull('deleted_at')
            ->get(['id', 'employee_no']);

        foreach ($employees as $employee) {
            $code = strtolower((string) $employee->employee_no);
            $code = (string) preg_replace('/^(b44|base44)-/', '', $code);

            if ($code === '' || preg_match('/^[a-z0-9]+$/', $code) !== 1) {
                continue;
            }

            $userIds = DB::table('users')
                ->where('email', 'like', 'base44-'.$code.'@%')
                ->pluck('id');

            if ($userIds->count() !== 1) {
                continue;
            }

            $userId = (int) $userIds->first();

            if (DB::table('employees')->where('user_id', $userId)->whereNull('deleted_at')->exists()) {
                continue;
            }

            DB::table('employees')
                ->where('id', $employee->id)
                ->update(['user_id' => $userId, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Veri eşleştirmesi geri alınmaz.
    }
};
