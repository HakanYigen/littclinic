<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mevcut hasta iletişim kayıtlarında SMS ve WhatsApp izinlerini açar.
 * Yeni kayıtlar zaten varsayılan olarak izinli oluşturulur.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('patient_contacts')
            ->where(function ($query): void {
                $query->where('sms_consent', false)->orWhere('whatsapp_consent', false);
            })
            ->update([
                'sms_consent' => true,
                'whatsapp_consent' => true,
            ]);
    }

    public function down(): void
    {
        // Veri dönüşü yok: bu migration hangi kayıtların önceden izinsiz
        // olduğunu bilmeden eski değerleri güvenle geri getiremez.
    }
};
