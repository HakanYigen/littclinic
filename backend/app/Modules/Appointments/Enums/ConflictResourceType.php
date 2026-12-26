<?php

namespace App\Modules\Appointments\Enums;

enum ConflictResourceType: string
{
    case Employee = 'employee';
    case Driver = 'driver';
    case Vehicle = 'vehicle';

    public function label(): string
    {
        return match ($this) {
            self::Employee => 'Personel',
            self::Driver => 'Sürücü',
            self::Vehicle => 'Araç',
        };
    }
}
