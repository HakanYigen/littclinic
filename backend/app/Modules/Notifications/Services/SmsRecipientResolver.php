<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Patients\Models\Patient;
use Illuminate\Support\Collection;

/**
 * SMS alıcı seçimi ve izin kontrolü (EK ŞARTNAME Modül 2 kuralları).
 * Gerçek gönderim Faz 8'de Netgsm adaptörüyle yapılır; bu sınıf hangi
 * numaraya gönderilebileceğine karar verir.
 *
 * Kurallar:
 * 1. Otomatik gönderim YALNIZCA birincil + aktif + SMS izinli kayda gider.
 * 2. Birincil yoksa/izinsizse otomatik alıcı yoktur; kullanıcı izinli
 *    alternatiflerden açık seçim yapar.
 * 3. Çoklu gönderim yalnızca açık seçimle.
 * 4. İzinsiz/aktif olmayan numaraya asla otomatik gönderim yapılmaz.
 */
class SmsRecipientResolver
{
    public function defaultRecipients(Patient $patient): Collection
    {
        $contact = $patient->contacts()
            ->where('is_active', true)
            ->where('sms_consent', true)
            ->whereNotNull('is_primary')
            ->first();

        return collect($contact ? [$contact] : []);
    }

    /**
     * Randevu hatırlatma alıcıları: birincil + aktif + SMS izinli kayıt;
     * WhatsApp Business yapılandırıldıysa WhatsApp izni olan birincil kayıt da
     * dahil edilir (kanal seçimi AppointmentService'te yapılır).
     */
    public function reminderRecipients(Patient $patient, bool $whatsappConfigured = false): Collection
    {
        return $patient->contacts()
            ->where('is_active', true)
            ->whereNotNull('is_primary')
            ->where(function ($query) use ($whatsappConfigured): void {
                $query->where('sms_consent', true);

                if ($whatsappConfigured) {
                    $query->orWhere('whatsapp_consent', true);
                }
            })
            ->get();
    }

    /**
     * Açık seçim listesi: aktif + SMS izinli tüm kayıtlar.
     */
    public function selectableRecipients(Patient $patient): Collection
    {
        return $patient->contacts()
            ->where('is_active', true)
            ->where('sms_consent', true)
            ->get();
    }

    /**
     * Açık seçilen kayıtlardan yalnızca aktif + SMS izinli olanlar geçer.
     */
    public function filterExplicit(Patient $patient, array $contactIds): Collection
    {
        $selected = collect($contactIds)->unique()->values();

        if ($selected->isEmpty()) {
            return collect();
        }

        return $patient->contacts()
            ->whereIn('id', $selected)
            ->where('is_active', true)
            ->where('sms_consent', true)
            ->get();
    }

    /**
     * Mükerrer gönderim koruması: aynı bağlam + referans + numara için tek
     * anahtar. Faz 8'de notification_logs üzerinde unique kısıtla zorlanır.
     */
    public static function deduplicationKey(string $context, int|string $referenceId, string $normalizedPhone): string
    {
        return sprintf('%s:%s:%s', $context, $referenceId, $normalizedPhone);
    }
}
