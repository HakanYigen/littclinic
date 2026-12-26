<?php

namespace Tests\Unit;

use App\Shared\Support\PhoneNormalizer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PhoneNormalizerTest extends TestCase
{
    public function test_normalizes_turkish_formats_to_e164(): void
    {
        $this->assertSame('+905321234567', PhoneNormalizer::normalize('0532 123 45 67'));
        $this->assertSame('+905321234567', PhoneNormalizer::normalize('5321234567'));
        $this->assertSame('+905321234567', PhoneNormalizer::normalize('+90 532 123 45 67'));
        $this->assertSame('+905321234567', PhoneNormalizer::normalize('90(532)123-45-67'));
    }

    public function test_normalizes_international_numbers(): void
    {
        $this->assertSame('+447700900123', PhoneNormalizer::normalize('+44 7700 900123'));
    }

    public function test_different_writings_of_same_number_are_equal(): void
    {
        $this->assertTrue(PhoneNormalizer::areSame('0532 123 45 67', '+905321234567'));
        $this->assertFalse(PhoneNormalizer::areSame('0532 123 45 67', '0533 123 45 67'));
    }

    public function test_empty_input_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PhoneNormalizer::normalize('   ');
    }
}
