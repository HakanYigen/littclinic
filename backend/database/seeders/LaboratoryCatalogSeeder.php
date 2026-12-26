<?php

namespace Database\Seeders;

use App\Modules\Laboratory\Models\LaboratoryTest;
use App\Modules\Laboratory\Models\SpecimenType;
use App\Modules\Laboratory\Models\TestCategory;
use App\Modules\Laboratory\Models\TestPanel;
use App\Modules\Users\Models\User;
use Illuminate\Database\Seeder;

/**
 * Standart laboratuvar kataloğu.
 *
 * Hasta/finans verisi değildir; tıbbi referans verisidir. Mevcut tahliller
 * `updateOrCreate` ile korunur, yeni tahliller eklenir. Idempotenttir.
 */
class LaboratoryCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = User::query()->orderBy('id')->value('id');

        $categoryIds = $this->seedCategories();
        $specimenIds = $this->seedSpecimenTypes();
        $testIds = $this->seedTests($categoryIds, $specimenIds, $adminId);

        $this->seedPanels($testIds, $adminId);
    }

    /**
     * @return array<string, int>
     */
    private function seedCategories(): array
    {
        $categories = [
            'biyokimya' => 'Biyokimya',
            'hematoloji' => 'Hematoloji',
            'idrar' => 'İdrar',
            'hormon' => 'Hormon',
            'seroloji' => 'Seroloji / İmmünoloji',
            'mikrobiyoloji' => 'Mikrobiyoloji',
            'kardiyak' => 'Kardiyak Belirteçler',
            'vitamin' => 'Vitamin / Mineral',
            'tumor' => 'Tümör Belirteçleri',
        ];

        $ids = [];

        foreach ($categories as $slug => $name) {
            $category = TestCategory::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'is_active' => true],
            );

            $ids[$slug] = $category->id;
        }

        return $ids;
    }

    /**
     * @return array<string, int>
     */
    private function seedSpecimenTypes(): array
    {
        $types = [
            'SERUM' => ['Serum', 'Biyokimya ve hormon testleri için tercih edilir.'],
            'PLAZMA' => ['Plazma (Sitratlı)', 'Koagülasyon testleri için sitratlı tüp.'],
            'TAM_KAN' => ['Tam Kan (EDTA)', 'Hematoloji testleri için EDTA’lı tüp.'],
            'URINE' => ['İdrar', 'Orta akım idrar örneği.'],
            'GAITA' => ['Gaita', 'Temiz kap içinde taze örnek.'],
            'SURUNTU' => ['Sürüntü', 'Steril sürüntü çubuğu.'],
            'BALGAM' => ['Balgam', 'Sabah balgam örneği.'],
            'BOS' => ['Beyin Omurilik Sıvısı', 'Steril tüpte BOS örneği.'],
            'DIGER' => ['Diğer', 'Diğer numune türleri.'],
        ];

        $ids = [];

        foreach ($types as $code => [$name, $description]) {
            $type = SpecimenType::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'description' => $description, 'is_active' => true],
            );

            $ids[$code] = $type->id;
        }

        return $ids;
    }

    /**
     * @param  array<string, int>  $categoryIds
     * @param  array<string, int>  $specimenIds
     * @return array<string, int>
     */
    private function seedTests(array $categoryIds, array $specimenIds, ?int $adminId): array
    {
        $tests = [
            // Biyokimya
            'GLU' => ['Açlık Kan Şekeri', 'biyokimya', 'SERUM', 'Açlık kan şekeri ölçümü.', ['8-12 saat açlık sonrası örnek verilmelidir.']],
            'BUN' => ['Üre', 'biyokimya', 'SERUM', 'Böbrek fonksiyonu değerlendirmesi.', []],
            'CREA' => ['Kreatinin', 'biyokimya', 'SERUM', 'Böbrek fonksiyonu değerlendirmesi.', []],
            'URIC' => ['Ürik Asit', 'biyokimya', 'SERUM', 'Ürik asit düzeyi.', []],
            'ALT' => ['Alanin Aminotransferaz', 'biyokimya', 'SERUM', 'Karaciğer fonksiyonu değerlendirmesi.', []],
            'AST' => ['Aspartat Aminotransferaz', 'biyokimya', 'SERUM', 'Karaciğer ve kas değerlendirmesi.', []],
            'GGT' => ['Gama Glutamil Transferaz', 'biyokimya', 'SERUM', 'Karaciğer ve safra yolu değerlendirmesi.', []],
            'ALP' => ['Alkalen Fosfataz', 'biyokimya', 'SERUM', 'Karaciğer ve kemik değerlendirmesi.', []],
            'TBIL' => ['Total Bilirubin', 'biyokimya', 'SERUM', 'Bilirubin düzeyi.', []],
            'DBIL' => ['Direkt Bilirubin', 'biyokimya', 'SERUM', 'Direkt bilirubin düzeyi.', []],
            'TP' => ['Total Protein', 'biyokimya', 'SERUM', 'Total protein düzeyi.', []],
            'ALB' => ['Albümin', 'biyokimya', 'SERUM', 'Albümin düzeyi.', []],
            'NA' => ['Sodyum', 'biyokimya', 'SERUM', 'Elektrolit dengesi.', []],
            'K' => ['Potasyum', 'biyokimya', 'SERUM', 'Elektrolit dengesi.', []],
            'CL' => ['Klor', 'biyokimya', 'SERUM', 'Elektrolit dengesi.', []],
            'CA' => ['Kalsiyum', 'biyokimya', 'SERUM', 'Kalsiyum düzeyi.', []],
            'P' => ['Fosfor', 'biyokimya', 'SERUM', 'Fosfor düzeyi.', []],
            'MG' => ['Magnezyum', 'biyokimya', 'SERUM', 'Magnezyum düzeyi.', []],
            'CHOL' => ['Total Kolesterol', 'biyokimya', 'SERUM', 'Lipid profili.', ['12 saat açlık sonrası örnek verilmelidir.']],
            'HDL' => ['HDL Kolesterol', 'biyokimya', 'SERUM', 'Lipid profili.', []],
            'LDL' => ['LDL Kolesterol', 'biyokimya', 'SERUM', 'Lipid profili.', []],
            'TG' => ['Trigliserid', 'biyokimya', 'SERUM', 'Lipid profili.', ['12 saat açlık sonrası örnek verilmelidir.']],
            'HBA1C' => ['HbA1c', 'biyokimya', 'TAM_KAN', 'Uzun dönem kan şekeri kontrolü.', []],
            'CRP' => ['C-Reaktif Protein', 'biyokimya', 'SERUM', 'Enflamasyon belirteci.', []],
            'RF' => ['Romatoid Faktör', 'biyokimya', 'SERUM', 'Romatolojik değerlendirme.', []],
            'ASO' => ['Antistreptolizin O', 'biyokimya', 'SERUM', 'Streptokok enfeksiyonu belirteci.', []],

            // Hematoloji
            'HEM' => ['Hemogram', 'hematoloji', 'TAM_KAN', 'Tam kan sayımı.', []],
            'ESR' => ['Eritrosit Sedimantasyon Hızı', 'hematoloji', 'TAM_KAN', 'Sedimantasyon hızı.', []],
            'RET' => ['Retikülosit', 'hematoloji', 'TAM_KAN', 'Retikülosit sayımı.', []],
            'PT' => ['Protrombin Zamanı', 'hematoloji', 'PLAZMA', 'Koagülasyon değerlendirmesi.', []],
            'INR' => ['INR', 'hematoloji', 'PLAZMA', 'Antikoagülan takibi.', []],
            'APTT' => ['Aktive Parsiyel Tromboplastin Zamanı', 'hematoloji', 'PLAZMA', 'Koagülasyon değerlendirmesi.', []],
            'FIB' => ['Fibrinojen', 'hematoloji', 'PLAZMA', 'Fibrinojen düzeyi.', []],
            'DDI' => ['D-Dimer', 'hematoloji', 'PLAZMA', 'Tromboz belirteci.', []],

            // İdrar
            'TIT' => ['Tam İdrar Tetkiki', 'idrar', 'URINE', 'İdrarın tam analizi.', ['Sabah ilk idrar örneği tercih edilir.']],
            'URC' => ['İdrar Kültürü', 'idrar', 'URINE', 'İdrar yolu enfeksiyonu kültürü.', ['Orta akım idrar örneği steril kapta alınmalıdır.']],
            'UMA' => ['Mikroalbümin', 'idrar', 'URINE', 'İdrar mikroalbümin düzeyi.', []],
            'UCR' => ['İdrar Kreatinin', 'idrar', 'URINE', 'İdrar kreatinin düzeyi.', []],
            'UPR' => ['İdrar Protein', 'idrar', 'URINE', 'İdrar protein düzeyi.', []],

            // Hormon
            'TSH' => ['Tiroid Stimülan Hormon', 'hormon', 'SERUM', 'Tiroid fonksiyonu.', []],
            'FT4' => ['Serbest T4', 'hormon', 'SERUM', 'Tiroid fonksiyonu.', []],
            'FT3' => ['Serbest T3', 'hormon', 'SERUM', 'Tiroid fonksiyonu.', []],
            'PRL' => ['Prolaktin', 'hormon', 'SERUM', 'Prolaktin düzeyi.', []],
            'FSH' => ['Follikül Stimülan Hormon', 'hormon', 'SERUM', 'Üreme hormonu.', []],
            'LH' => ['Luteinizan Hormon', 'hormon', 'SERUM', 'Üreme hormonu.', []],
            'E2' => ['Estradiol', 'hormon', 'SERUM', 'Östrojen düzeyi.', []],
            'TES' => ['Testosteron', 'hormon', 'SERUM', 'Testosteron düzeyi.', []],
            'INS' => ['İnsülin', 'hormon', 'SERUM', 'İnsülin düzeyi.', ['8 saat açlık sonrası örnek verilmelidir.']],
            'CORT' => ['Kortizol', 'hormon', 'SERUM', 'Kortizol düzeyi.', ['Sabah 08:00 civarında örnek verilmelidir.']],
            'BHCG' => ['Beta HCG', 'hormon', 'SERUM', 'Gebelik hormonu.', []],

            // Seroloji / İmmünoloji
            'HBSAG' => ['HBsAg', 'seroloji', 'SERUM', 'Hepatit B yüzey antijeni.', []],
            'ANTI_HBS' => ['Anti-HBs', 'seroloji', 'SERUM', 'Hepatit B bağışıklığı.', []],
            'ANTI_HCV' => ['Anti-HCV', 'seroloji', 'SERUM', 'Hepatit C antikoru.', []],
            'ANTI_HIV' => ['Anti-HIV', 'seroloji', 'SERUM', 'HIV antikoru.', []],
            'VDRL' => ['VDRL', 'seroloji', 'SERUM', 'Sifiliz taraması.', []],
            'TOXO_IGG' => ['Toxoplasma IgG', 'seroloji', 'SERUM', 'Toxoplasma IgG antikoru.', []],
            'TOXO_IGM' => ['Toxoplasma IgM', 'seroloji', 'SERUM', 'Toxoplasma IgM antikoru.', []],
            'RUB_IGG' => ['Rubella IgG', 'seroloji', 'SERUM', 'Rubella IgG antikoru.', []],
            'RUB_IGM' => ['Rubella IgM', 'seroloji', 'SERUM', 'Rubella IgM antikoru.', []],
            'CMV_IGG' => ['CMV IgG', 'seroloji', 'SERUM', 'CMV IgG antikoru.', []],
            'CMV_IGM' => ['CMV IgM', 'seroloji', 'SERUM', 'CMV IgM antikoru.', []],

            // Mikrobiyoloji
            'KULTUR' => ['Genel Kültür', 'mikrobiyoloji', 'SURUNTU', 'Genel mikrobiyolojik kültür.', ['Steril sürüntü çubuğu ile örnek alınmalıdır.']],
            'STREP' => ['Boğaz Kültürü', 'mikrobiyoloji', 'SURUNTU', 'Streptokok kültürü.', ['Boğaz sürüntüsü steril çubukla alınmalıdır.']],
            'GAITA_K' => ['Gaita Kültürü', 'mikrobiyoloji', 'GAITA', 'Gaita kültürü.', ['Temiz kap içinde taze örnek getirilmelidir.']],
            'PARAZIT' => ['Gaita Parazit', 'mikrobiyoloji', 'GAITA', 'Gaita parazit incelemesi.', ['Temiz kap içinde taze örnek getirilmelidir.']],

            // Kardiyak
            'TROP' => ['Troponin I', 'kardiyak', 'SERUM', 'Miyokard hasarı belirteci.', []],
            'CKMB' => ['CK-MB', 'kardiyak', 'SERUM', 'Kardiyak kas enzimi.', []],
            'BNP' => ['BNP', 'kardiyak', 'PLAZMA', 'Kalp yetmezliği belirteci.', []],

            // Vitamin / Mineral
            'B12' => ['Vitamin B12', 'vitamin', 'SERUM', 'B12 vitamini düzeyi.', []],
            'FOL' => ['Folik Asit', 'vitamin', 'SERUM', 'Folik asit düzeyi.', []],
            'FER' => ['Ferritin', 'vitamin', 'SERUM', 'Demir deposu göstergesi.', []],
            'IRON' => ['Demir', 'vitamin', 'SERUM', 'Serum demir düzeyi.', []],
            'TIBC' => ['Total Demir Bağlama Kapasitesi', 'vitamin', 'SERUM', 'Demir bağlama kapasitesi.', []],
            'VITD' => ['25-OH Vitamin D', 'vitamin', 'SERUM', 'D vitamini düzeyi.', []],

            // Tümör belirteçleri
            'AFP' => ['Alfa Fetoprotein', 'tumor', 'SERUM', 'Tümör belirteci.', []],
            'CEA' => ['Karsinoembriyonik Antijen', 'tumor', 'SERUM', 'Tümör belirteci.', []],
            'CA125' => ['CA 125', 'tumor', 'SERUM', 'Tümör belirteci.', []],
            'CA153' => ['CA 15-3', 'tumor', 'SERUM', 'Tümör belirteci.', []],
            'CA199' => ['CA 19-9', 'tumor', 'SERUM', 'Tümör belirteci.', []],
            'PSA' => ['Prostat Spesifik Antijen', 'tumor', 'SERUM', 'Prostat belirteci.', []],
        ];

        $ids = [];

        foreach ($tests as $code => [$name, $categorySlug, $specimenCode, $description, $preparations]) {
            $test = LaboratoryTest::query()->updateOrCreate(
                ['code' => $code],
                [
                    'category_id' => $categoryIds[$categorySlug],
                    'name' => $name,
                    'description' => $description,
                    'is_active' => true,
                    'is_approved' => true,
                    'approved_by' => $adminId,
                    'approved_at' => now(),
                ],
            );

            $test->specimenRequirements()->delete();
            $test->specimenRequirements()->create([
                'specimen_type_id' => $specimenIds[$specimenCode],
                'is_required' => true,
            ]);

            $test->preparationInstructions()->delete();

            foreach ($preparations as $index => $instruction) {
                $test->preparationInstructions()->create([
                    'instruction' => $instruction,
                    'sort_order' => $index,
                ]);
            }

            $ids[$code] = $test->id;
        }

        return $ids;
    }

    /**
     * @param  array<string, int>  $testIds
     */
    private function seedPanels(array $testIds, ?int $adminId): void
    {
        $panels = [
            'TEMEL' => ['Temel Check-Up', ['GLU', 'HEM', 'TIT', 'CREA', 'ALT', 'AST', 'CHOL', 'TSH']],
            'BIYOKIMYA' => ['Biyokimya Paneli', ['GLU', 'BUN', 'CREA', 'URIC', 'ALT', 'AST', 'GGT', 'ALP', 'TBIL', 'TP', 'ALB', 'NA', 'K', 'CL', 'CA']],
            'LIPID' => ['Lipid Paneli', ['CHOL', 'HDL', 'LDL', 'TG']],
            'TIROID' => ['Tiroid Paneli', ['TSH', 'FT3', 'FT4']],
            'HEMOGRAM' => ['Hemogram Paneli', ['HEM']],
            'IDRAR' => ['İdrar Paneli', ['TIT']],
            'KARACIGER' => ['Karaciğer Paneli', ['ALT', 'AST', 'GGT', 'ALP', 'TBIL', 'DBIL', 'TP', 'ALB']],
            'BOBREK' => ['Böbrek Paneli', ['BUN', 'CREA', 'URIC', 'NA', 'K', 'CL', 'CA', 'P']],
            'DEMIR' => ['Demir Paneli', ['FER', 'IRON', 'TIBC']],
            'VITAMIN' => ['Vitamin Paneli', ['B12', 'FOL', 'VITD']],
            'KARDIYAK' => ['Kardiyak Panel', ['TROP', 'CKMB', 'BNP']],
            'TUMOR' => ['Tümör Belirteçleri', ['AFP', 'CEA', 'CA125', 'CA153', 'CA199', 'PSA']],
        ];

        foreach ($panels as $code => [$name, $testCodes]) {
            $panel = TestPanel::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'is_active' => true,
                    'is_approved' => true,
                    'approved_by' => $adminId,
                    'approved_at' => now(),
                ],
            );

            $panel->tests()->sync(array_map(
                fn (string $testCode): int => $testIds[$testCode],
                $testCodes,
            ));
        }
    }
}
