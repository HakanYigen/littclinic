<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bildirimler (SMS/WhatsApp gönderim geçmişi, sağlayıcı durumu) yalnızca
 * yönetici rollerinde kalır (süper admin / işletme yöneticisi).
 * Resepsiyon rolünden `notifications.logs.view` izni kaldırılır.
 */
return new class extends Migration
{
    public function up(): void
    {
        $roleId = DB::table('roles')->where('slug', 'reception')->value('id');
        $permissionId = DB::table('permissions')->where('name', 'notifications.logs.view')->value('id');

        if ($roleId !== null && $permissionId !== null) {
            DB::table('role_permissions')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->delete();
        }
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('slug', 'reception')->value('id');
        $permissionId = DB::table('permissions')->where('name', 'notifications.logs.view')->value('id');

        if ($roleId !== null && $permissionId !== null) {
            $exists = DB::table('role_permissions')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->exists();

            if (! $exists) {
                DB::table('role_permissions')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};
