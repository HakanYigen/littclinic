<?php

namespace App\Modules\Appointments\Enums;

enum AppointmentStatus: string
{
    case Scheduled = 'scheduled';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    /**
     * Personel/sürücü/araç uygunluğunu bloke eden durumlar (DECISIONS D-009).
     */
    public function blocksAvailability(): bool
    {
        return in_array($this, [self::Scheduled, self::Confirmed, self::Completed], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Planlandı',
            self::Confirmed => 'Onaylandı',
            self::Completed => 'Tamamlandı',
            self::Cancelled => 'İptal Edildi',
            self::NoShow => 'Gelmedi',
        };
    }
}
