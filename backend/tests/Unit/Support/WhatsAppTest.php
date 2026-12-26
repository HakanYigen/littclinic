<?php

namespace Tests\Unit\Support;

use App\Shared\Support\WhatsApp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WhatsAppTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function phoneProvider(): array
    {
        return [
            'ulusal yazım' => ['0500 000 00 01', '905000000001'],
            'uluslararası yazım' => ['+90 500 000 00 01', '905000000001'],
            '10 haneli' => ['5000000001', '905000000001'],
            '00 öneki' => ['0090 500 000 00 01', '905000000001'],
            'sabit hat' => ['0224 000 00 00', '902240000000'],
            'boşluklu' => [' 0500-000-00-01 ', '905000000001'],
        ];
    }

    #[DataProvider('phoneProvider')]
    public function test_number_is_normalized_to_international_format(string $input, string $expected): void
    {
        $this->assertSame($expected, WhatsApp::normalize($input));
    }

    public function test_empty_number_produces_empty_url(): void
    {
        $this->assertNull(WhatsApp::normalize(''));
        $this->assertSame('', WhatsApp::url(''));
    }

    public function test_appointment_url_encodes_turkish_message(): void
    {
        $url = WhatsApp::appointmentUrl('0500 000 00 01');

        $this->assertSame(
            'https://wa.me/905000000001?text=Merhaba%2C%20randevu%20olu%C5%9Fturmak%20istiyorum.',
            $url,
        );
    }
}
