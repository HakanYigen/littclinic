<?php

use App\Shared\Support\DisplayColor;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Personel renkleri: olmayanlara paletten renk atanır, aynı rengi
     * paylaşan personelden sonrakine yeni renk verilir. Böylece takvimlerde
     * her personel ayırt edilebilir olur.
     */
    public function up(): void
    {
        $employeeUserIds = DB::table('employees')
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->all();

        // Personel dışındaki kullanıcıların renkleri rezerve edilir.
        $used = DB::table('users')
            ->whereNotIn('id', $employeeUserIds)
            ->whereNotNull('display_color')
            ->pluck('display_color')
            ->filter(fn ($color) => is_string($color))
            ->map(fn (string $color) => mb_strtolower(trim($color)))
            ->values()
            ->all();

        $employees = DB::table('users')
            ->whereIn('id', $employeeUserIds)
            ->orderBy('id')
            ->get(['id', 'display_color']);

        foreach ($employees as $user) {
            $color = is_string($user->display_color) && preg_match('/^#[0-9a-fA-F]{6}$/', $user->display_color) === 1
                ? $user->display_color
                : null;

            if ($color === null || in_array(mb_strtolower($color), $used, true)) {
                $color = DisplayColor::nextAvailable($used);

                DB::table('users')->where('id', $user->id)->update([
                    'display_color' => $color,
                    'updated_at' => now(),
                ]);
            }

            $used[] = mb_strtolower($color);
        }

        // Kalan renksiz kullanıcılar (personel dışı) da renk alır.
        $colorlessIds = DB::table('users')
            ->whereNull('display_color')
            ->orderBy('id')
            ->pluck('id');

        foreach ($colorlessIds as $id) {
            $color = DisplayColor::nextAvailable($used);

            DB::table('users')->where('id', $id)->update([
                'display_color' => $color,
                'updated_at' => now(),
            ]);

            $used[] = mb_strtolower($color);
        }
    }

    public function down(): void
    {
        // Atanan renkler geri alınmaz; personel renkleri kalıcıdır.
    }
};
