<?php

namespace Tests\Unit;

use App\Modules\Printing\Services\Epl2LabelBuilder;
use Tests\TestCase;

class Epl2LabelBuilderTest extends TestCase
{
    private Epl2LabelBuilder $builder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->builder = new Epl2LabelBuilder;
    }

    private function label(array $overrides = []): string
    {
        return $this->builder->specimenLabel(array_merge([
            'barcode_value' => 'MBSP00000001',
            'patient_name' => 'Ayşe Yılmaz',
            'patient_no' => 'MB-000001',
            'specimen_no' => 'SP-000001',
            'specimen_type' => 'Serum',
            'printed_at' => '10.12.2026 14:30',
        ], $overrides));
    }

    public function test_generates_50x25mm_label_structure(): void
    {
        $label = $this->label();

        $this->assertStringStartsWith("N\n", $label);
        $this->assertStringContainsString('q400', $label); // 50 mm ≈ 400 dot
        $this->assertStringContainsString('Q200,24', $label); // 25 mm ≈ 200 dot
        $this->assertStringContainsString('P1', $label);
        $this->assertStringContainsString('LITTCLINIC', $label);
    }

    public function test_barcode_value_is_never_truncated(): void
    {
        $long = 'MBSP1234567890ABCDEF';
        $label = $this->label(['barcode_value' => $long]);

        $this->assertStringContainsString($long, $label);
    }

    public function test_turkish_characters_are_transliterated(): void
    {
        $label = $this->label(['patient_name' => 'Şükrü Öztürk Çığır']);

        $this->assertStringContainsString('Sukru Ozturk Cigir', $label);
        $this->assertStringNotContainsString('Ş', $label);
    }

    public function test_quotes_are_sanitized(): void
    {
        $label = $this->label(['patient_name' => 'Ali "Veli" Kaya']);

        // EPL2 metin alanı çift tırnakla sınırlı; gömülü tırnak olmamalı
        $dataLine = collect(explode("\n", $label))->first(fn (string $line) => str_contains($line, 'Ali'));
        $this->assertNotNull($dataLine);
        $this->assertSame(2, substr_count($dataLine, '"'));
    }

    public function test_long_patient_name_is_truncated(): void
    {
        $label = $this->label(['patient_name' => str_repeat('A', 100)]);

        $nameLine = collect(explode("\n", $label))->first(fn (string $line) => str_contains($line, 'AAAA'));
        $this->assertNotNull($nameLine);
        $this->assertLessThanOrEqual(22, mb_strlen(trim(explode('"', $nameLine)[1])));

        // Kısaltma barkodu etkilemez
        $this->assertStringContainsString('MBSP00000001', $label);
    }

    public function test_all_coordinates_fit_inside_label(): void
    {
        $label = $this->label();

        foreach (explode("\n", $label) as $line) {
            if (preg_match('/^[AB](\d+),(\d+),/', $line, $matches)) {
                $this->assertLessThan(400, (int) $matches[1], "x koordinatı sınır dışı: {$line}");
                $this->assertLessThan(200, (int) $matches[2], "y koordinatı sınır dışı: {$line}");
            }
        }
    }

    public function test_test_label_contains_device_name_and_test_barcode(): void
    {
        $label = $this->builder->testLabel('Zebra TLP 2844');

        $this->assertStringContainsString('TEST BASKI', $label);
        $this->assertStringContainsString('Zebra TLP 2844', $label);
        $this->assertStringContainsString('TEST0001', $label);
    }
}
