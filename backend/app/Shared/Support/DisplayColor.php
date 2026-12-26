<?php

namespace App\Shared\Support;

final class DisplayColor
{
    /**
     * Kullanıcı id'sine göre deterministik renk: her render'da aynı sonucu verir.
     */
    public static function forId(int|string $id): string
    {
        $palette = config('littclinic.display_colors', ['#4262ff']);

        return $palette[((int) $id - 1) % count($palette)] ?? config('littclinic.default_display_color');
    }

    /**
     * Henüz kullanılmayan ilk palet rengi. Palet tükenirse döngüye girer;
     * böylece her personel mümkün olduğunca benzersiz renk alır.
     *
     * @param  array<int, string|null>  $usedColors
     */
    public static function nextAvailable(array $usedColors = []): string
    {
        $palette = config('littclinic.display_colors', ['#4262ff']);

        $used = array_filter(array_map(
            fn ($color) => is_string($color) ? mb_strtolower(trim($color)) : null,
            $usedColors,
        ));

        foreach ($palette as $color) {
            if (! in_array(mb_strtolower($color), $used, true)) {
                return $color;
            }
        }

        return $palette[count($used) % count($palette)] ?? config('littclinic.default_display_color');
    }
}
