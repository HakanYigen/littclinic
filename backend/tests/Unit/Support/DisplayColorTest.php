<?php

namespace Tests\Unit\Support;

use App\Shared\Support\DisplayColor;
use Tests\TestCase;

class DisplayColorTest extends TestCase
{
    public function test_returns_first_unused_palette_color(): void
    {
        $first = config('littclinic.display_colors')[0];

        $this->assertSame($first, DisplayColor::nextAvailable([]));
    }

    public function test_skips_colors_already_in_use_case_insensitively(): void
    {
        $palette = config('littclinic.display_colors');

        $color = DisplayColor::nextAvailable([strtoupper($palette[0]), $palette[1]]);

        $this->assertSame($palette[2], $color);
    }

    public function test_for_id_is_deterministic(): void
    {
        $this->assertSame(DisplayColor::forId(7), DisplayColor::forId(7));
    }
}
