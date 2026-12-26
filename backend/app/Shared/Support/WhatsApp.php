<?php

namespace App\Shared\Support;

/**
 * WhatsApp tıklama bağlantısı üretir.
 *
 * `wa.me` ülke koduyla çalışır: "0500 000 00 01" doğrudan verilirse WhatsApp
 * numarayı +53 (Küba) olarak yorumlar. Bu yardımcı TR numaralarını
 * "905000000001" biçimine çevirir.
 */
final class WhatsApp
{
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        // 0090... → 90...
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        // 0500 000 00 01 → 905000000001
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return '90'.substr($digits, 1);
        }

        // 905000000001 → olduğu gibi
        if (strlen($digits) === 12 && str_starts_with($digits, '90')) {
            return $digits;
        }

        // 500 000 00 01 → 905000000001
        if (strlen($digits) === 10 && str_starts_with($digits, '5')) {
            return '90'.$digits;
        }

        return $digits;
    }

    public static function url(?string $phone, ?string $message = null): string
    {
        $digits = self::normalize($phone);

        if ($digits === null) {
            return '';
        }

        $url = 'https://wa.me/'.$digits;

        if ($message !== null && $message !== '') {
            $url .= '?text='.rawurlencode($message);
        }

        return $url;
    }

    public static function appointmentUrl(?string $phone): string
    {
        return self::url($phone, 'Merhaba, randevu oluşturmak istiyorum.');
    }
}
