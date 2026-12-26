<?php

namespace App\Modules\Laboratory\Enums;

enum SpecimenStatus: string
{
    case Pending = 'pending';
    case ReadyForCollection = 'ready_for_collection';
    case Collected = 'collected';
    case Printed = 'printed';
    case HandedOver = 'handed_over';
    case Cancelled = 'cancelled';

    /**
     * Gerçek durum geçiş kuralları; uygunsuz geçiş reddedilir.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::ReadyForCollection, self::Cancelled],
            self::ReadyForCollection => [self::Collected, self::Cancelled],
            self::Collected => [self::Printed, self::HandedOver, self::Cancelled],
            self::Printed => [self::HandedOver],
            self::HandedOver, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Bekliyor',
            self::ReadyForCollection => 'Kan Alma Bekliyor',
            self::Collected => 'Alındı',
            self::Printed => 'Etiket Basıldı',
            self::HandedOver => 'Teslim Edildi',
            self::Cancelled => 'İptal Edildi',
        };
    }

    /**
     * İptal edilen numune talep bütünlüğünde sayılmaz.
     */
    public function isActive(): bool
    {
        return $this !== self::Cancelled;
    }
}
