<?php

namespace App\Shared\Support;

use InvalidArgumentException;

/**
 * Telefon numaraları E.164 benzeri tek biçime normalize edilir:
 * "+" + ülke kodu + numara (TR: +905xxxxxxxxx).
 * Aynı numaranın farklı yazımları mükerrer kayıt oluşturmaz.
 */
final class PhoneNormalizer
{
    public static function normalize(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';

        if ($digits === '') {
            throw new InvalidArgumentException('Telefon numarası boş olamaz.');
        }

        // "0532 123 45 67" → 11 hane, 0 ile başlar → TR uluslararası
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return '+9'.$digits;
        }

        // "90 532 123 45 67" → 12 hane, 90 ile başlar → TR
        if (strlen($digits) === 12 && str_starts_with($digits, '90')) {
            return '+'.$digits;
        }

        // "532 123 45 67" → 10 hane, 5 ile başlar → TR
        if (strlen($digits) === 10 && str_starts_with($digits, '5')) {
            return '+90'.$digits;
        }

        // Uluslararası numara (başında + olan girdiler dahil)
        if (strlen($digits) >= 8 && strlen($digits) <= 15) {
            return '+'.$digits;
        }

        throw new InvalidArgumentException('Geçerli bir telefon numarası girin.');
    }

    public static function areSame(string $first, string $second): bool
    {
        return self::normalize($first) === self::normalize($second);
    }
}
