<?php

namespace App\Modules\Printing\Services;

use Illuminate\Support\Str;

/**
 * 50×25 mm Zebra TLP 2844 etiketi için EPL2 komut üreticisi.
 *
 * Tasarım kuralları:
 * - Yalnızca sunucu tarafında üretilir; kullanıcı girdisi raw komut olarak çalıştırılmaz.
 * - Metinler ASCII'ye çevrilir (yazıcı fontları Türkçe karakterleri garanti etmez),
 *   tırnak karakterleri temizlenir, uzun adlar güvenli biçimde kısaltılır.
 * - Barkod değeri ASLA kısaltılmaz.
 * - Koordinatlar etiket sınırları içinde kalır (400×200 dot @203 dpi).
 *
 * Gerçek çıktı cihazda doğrulandı: Zebra TLP 2844, USB doğrudan RAW taşıma.
 */
class Epl2LabelBuilder
{
    /**
     * @param  array{barcode_value: string, patient_name?: string|null, patient_no?: string|null, specimen_no?: string|null, specimen_type?: string|null, printed_at?: string|null}  $data
     */
    public function specimenLabel(array $data): string
    {
        $config = config('littclinic.printer');

        $width = (int) $config['width_dots'];
        $length = (int) $config['length_dots'];
        $gap = (int) $config['gap_dots'];

        $barcode = $this->ascii((string) $data['barcode_value']);

        $name = $this->truncate($this->ascii((string) ($data['patient_name'] ?? '')), 22);
        $patientNo = $this->truncate($this->ascii((string) ($data['patient_no'] ?? '')), 12);
        $specimenNo = $this->truncate($this->ascii((string) ($data['specimen_no'] ?? '')), 12);
        $specimenType = $this->truncate($this->ascii((string) ($data['specimen_type'] ?? '')), 16);
        $printedAt = $this->truncate($this->ascii((string) ($data['printed_at'] ?? now()->format('d.m.Y H:i'))), 20);

        $meta = $patientNo.' / '.$specimenNo;
        $barcodeNarrow = $this->barcodeNarrow($barcode, (int) $config['barcode_narrow'], $width);

        $lines = [
            'N',
            'q'.$width,
            'Q'.$length.','.$gap,
            'D15',
            'S2',
            'A40,4,0,3,1,1,N,"LITTCLINIC"',
            sprintf(
                'B40,28,0,%d,%d,%d,%d,B,"%s"',
                (int) $config['barcode_type'],
                $barcodeNarrow,
                $barcodeNarrow * 2,
                (int) $config['barcode_height'],
                $barcode,
            ),
            'A40,78,0,3,1,1,N,"'.$name.'"',
            'A40,106,0,2,1,1,N,"'.$meta.'"',
            'A40,128,0,2,1,1,N,"'.$specimenType.'"',
            'A40,150,0,2,1,1,N,"'.$printedAt.'"',
            'P1',
        ];

        return implode("\n", $lines)."\n";
    }

    /**
     * Test baskısı: doğrulama için kısa bir etiket.
     */
    public function testLabel(string $deviceName): string
    {
        $config = config('littclinic.printer');

        $width = (int) $config['width_dots'];
        $device = $this->truncate($this->ascii($deviceName), 26);
        $printedAt = now()->format('d.m.Y H:i');

        return implode("\n", [
            'N',
            'q'.$width,
            'Q'.(int) $config['length_dots'].','.(int) $config['gap_dots'],
            'D15',
            'S2',
            'A40,4,0,4,1,1,N,"LITTCLINIC"',
            'A40,40,0,3,1,1,N,"TEST BASKI"',
            'A40,66,0,2,1,1,N,"'.$device.'"',
            'A40,88,0,1,1,1,N,"'.$printedAt.'"',
            'B40,104,0,'.(int) $config['barcode_type'].',2,4,28,B,"TEST0001"',
            'P1',
        ])."\n";
    }

    /**
     * Barkod etikete sığmıyorsa çubuk genişliğini küçültür.
     *
     * Barkod x=40'tan başlar; sağda en az 8 nokta boşluk bırakılır.
     */
    private function barcodeNarrow(string $value, int $preferred, int $labelWidth, int $startX = 40, int $margin = 8): int
    {
        $modules = 11 * (mb_strlen($value) + 2) + 13;
        $available = max(1, $labelWidth - $startX - $margin);
        $maxNarrow = max(1, (int) floor($available / $modules));

        return max(1, min($preferred, $maxNarrow));
    }

    /**
     * Türkçe karakterleri ASCII karşılığına çevirir; tırnakları temizler.
     * EPL2 metin alanı çift tırnakla sınırlandığı için gömülü tırnak güvenli değildir.
     */
    public function ascii(string $text): string
    {
        $map = [
            'ı' => 'i', 'İ' => 'I', 'ş' => 's', 'Ş' => 'S', 'ğ' => 'g', 'Ğ' => 'G',
            'ü' => 'u', 'Ü' => 'U', 'ö' => 'o', 'Ö' => 'O', 'ç' => 'c', 'Ç' => 'C',
            'â' => 'a', 'Â' => 'A', 'î' => 'i', 'Î' => 'I', 'û' => 'u', 'Û' => 'U',
        ];

        $text = strtr($text, $map);
        $text = Str::ascii($text);

        return trim(preg_replace('/[^A-Za-z0-9 \-\/\.:,]/', '', $text) ?? '');
    }

    public function truncate(string $text, int $maxLength): string
    {
        return mb_substr($text, 0, $maxLength);
    }
}
