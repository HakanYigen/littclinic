<?php

namespace App\Modules\Appointments\Enums;

enum LocationType: string
{
    case Center = 'center';
    case Home = 'home';

    public function label(): string
    {
        return match ($this) {
            self::Center => 'Merkezde',
            self::Home => 'Evde',
        };
    }
}
