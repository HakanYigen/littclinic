<?php

namespace App\Modules\Appointments\Enums;

enum WaitPolicy: string
{
    case Wait = 'wait';
    case DropOff = 'drop_off';

    public function label(): string
    {
        return match ($this) {
            self::Wait => 'Seans boyunca bekler',
            self::DropOff => 'Bırakıp ayrılır',
        };
    }
}
