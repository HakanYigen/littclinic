<?php

namespace App\Modules\Finance\Enums;

enum InvoiceStatus: string
{
    case Open = 'open';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Açık',
            self::PartiallyPaid => 'Kısmi Ödendi',
            self::Paid => 'Ödendi',
            self::Cancelled => 'İptal Edildi',
        };
    }

    /**
     * Ödenen tutara göre durum (iptal hariç).
     */
    public static function fromAmounts(string $total, string $paid): self
    {
        $total = round((float) $total, 2);
        $paid = round((float) $paid, 2);

        if ($paid <= 0) {
            return self::Open;
        }

        return $paid >= $total ? self::Paid : self::PartiallyPaid;
    }
}
