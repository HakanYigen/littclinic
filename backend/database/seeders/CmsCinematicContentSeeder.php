<?php

namespace Database\Seeders;

use App\Modules\Cms\Models\Faq;
use App\Modules\Cms\Models\Menu;
use App\Modules\Cms\Models\MenuItem;
use App\Modules\Cms\Models\Page;
use App\Modules\Cms\Models\PageRevision;
use App\Modules\Cms\Models\SiteSetting;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\ServiceCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Kurumsal sitenin sinematik bölümlerini ve doğrulanmış hizmet kataloğunu
 * idempotent biçimde yükler. Uydurma fiyat, yorum, sertifika veya sağlık
 * iddiası içermez; içerik kurgusal demo verilerinden oluşur.
 */
class CmsCinematicContentSeeder extends Seeder
{
    public function run(): void
    {
        $categories = $this->seedCategories();
        $services = $this->seedServices($categories);

        $this->ensureCorePages();
        $this->seedSettings();
        $this->seedLegalRiskPages();
        $this->seedFaqs();

        // Panelden yapılan düzenlemelerin üzerine yazmamak için bölüm
        // yerleşimi yalnızca bir kez uygulanır.
        if (! SiteSetting::query()->where('key', 'cms.cinematic_seeded')->exists()) {
            $this->seedHome($services);
            $this->seedServicesPage();
            $this->seedTeamPage();
            $this->seedMembershipPage('plus-abonelik', 'Plus', 'plus');
            $this->seedMembershipPage('best-plus-abonelik', 'Best Plus', 'best');

            SiteSetting::query()->updateOrCreate(
                ['key' => 'cms.cinematic_seeded'],
                ['value' => now()->toIso8601String()],
            );
        }
    }

    /**
     * S.S.S. kayıtları: yalnızca sitede yer alan hizmet, iletişim ve üyelik
     * bilgilerine dayanır; fiyat, süre, kampanya veya taahhüt içermez.
     * Mevcut soruların üzerine yazmaz (firstOrCreate).
     */
    private function seedFaqs(): void
    {
        $faqs = [
            ['LittClinic hangi hizmet alanlarında hizmet veriyor?', 'LittClinic; özel sağlık, online sağlık, laboratuvar ve LittBeauty güzellik hizmetlerini evde, merkezde ve online olarak sunar.'],
            ['Hizmetler evde mi, merkezde mi, yoksa online mı sunuluyor?', 'İhtiyaca göre evde veya merkezde sağlık hizmeti sunulur; online doktor muayenesi, diyetisyen ve klinik psikolog görüşmeleri gibi hizmetler ise görüntülü görüşme veya uzaktan destekle yürütülür.'],
            ['Online doktora nasıl erişebilirim?', 'Online doktor hizmeti 7/24 erişimle sunulur. Online Doktor (7/24) veya Online Doktor Muayenesi hizmeti için telefon, WhatsApp ya da iletişim formu üzerinden bize ulaşabilirsiniz.'],
            ['Hangi sağlık hizmetlerinden yararlanabilirim?', 'Enjeksiyon, serum, sonda, pansuman (dikiş alımı dahil), EKG ve tansiyon takibi, lavman, profesyonel fizik tedavi ve Moxo ve WISC-IV gibi testlerle desteklenen gelişimsel terapi seansları sunulur.'],
            ['Laboratuvar hizmetleri neleri kapsıyor?', 'Özel laboratuvar bünyesinde gebelik ve hormon testleri, detaylı alerji testleri, gıda intolerans testi, Fetal-DNA ve özel genetik tahliller, detaylı vitamin ve mineral kontrolü ile check-up hizmetleri yer alır.'],
            ['Diyetisyen, klinik psikolog ve diğer uzmanlardan nasıl destek alabilirim?', 'Diyetisyen desteği yüz yüze veya online, klinik psikolog görüşmesi online ya da yüz yüze planlanabilir. Ekibimizde hekimler, uzman hemşireler, laborant, fizyoterapistler, çocuk gelişim uzmanı ve make-up artistler de görev alır.'],
            ['LittBeauty hangi güzellik ve bakım hizmetlerini sunuyor?', 'LittBeauty kapsamında cilt bakımı, piercing uygulaması ve make-up & saç tasarımı hizmetleri sunulur.'],
            ['Plus ve Best Plus üyelikleri neleri kapsıyor?', 'Plus üyeliği 7/24 online doktor erişimi, enjeksiyon, serum, sonda, pansuman, EKG/tansiyon ve lavman hizmetleri ile laboratuvar, diyetisyen, klinik psikolog, check-up, cilt bakımı ve piercing hizmetlerinde ayrıcalık içerir. Best Plus; aile kapsamlı üyelik olup bunlara ek olarak bölgesel incelme ve Quantum analizini de kapsar. Güncel koşullar ve puanlama sistemi hakkında bize ulaşabilirsiniz.'],
            ['Randevu veya bilgi talebi için nasıl iletişime geçebilirim?', 'Telefon: 0224 000 00 00, cep/WhatsApp: 0500 000 00 01, e-posta: info@littclinic.example veya /site/iletisim adresindeki iletişim formu üzerinden bize ulaşabilirsiniz. Talebiniz sonrasında ekibimiz hizmet kapsamı ve uygun zamanlama için sizinle iletişime geçer.'],
            ['LittClinic nerede?', 'LittClinic, Örnek Mahallesi Örnek Cadde No: 1, Örnek İlçe / Örnek İl adresinde yer alır; evde ve merkezde hizmet verir.'],
        ];

        foreach ($faqs as $index => [$question, $answer]) {
            Faq::query()->firstOrCreate(
                ['question' => $question],
                ['answer' => $answer, 'is_active' => true, 'sort_order' => $index + 1],
            );
        }
    }

    /**
     * Temiz kurulumda kurumsal site sayfalarını ve ana menüyü oluşturur.
     * Mevcut kayıtlar korunur (firstOrCreate).
     */
    private function ensureCorePages(): void
    {
        $definitions = [
            'home' => ['Ana Sayfa', 'home'],
            'hizmetler' => ['Hizmetler', 'default'],
            'ekip' => ['Ekip', 'default'],
            'hakkimizda' => ['Hakkımızda', 'default'],
            'plus-abonelik' => ['Plus Abonelik', 'default'],
            'best-plus-abonelik' => ['Best Plus Abonelik', 'default'],
            'iletisim' => ['İletişim', 'default'],
            'kvkk' => ['KVKK ve Ticari İletişim Onayı', 'legal'],
        ];

        foreach ($definitions as $slug => [$title, $template]) {
            Page::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'title' => $title,
                    'template' => $template,
                    'status' => Page::STATUS_PUBLISHED,
                    'published_at' => now(),
                ],
            );
        }

        $menu = Menu::query()->firstOrCreate(['code' => 'main'], ['name' => 'Ana Menü']);

        $items = [
            ['Ana Sayfa', '/site'],
            ['Hizmetler', '/site/hizmetler'],
            ['İletişim', '/site/iletisim'],
            ['Hakkımızda', '/site/hakkimizda'],
            ['Ekip', '/site/ekip'],
            ['Plus Abonelik', '/site/plus-abonelik'],
            ['Best Plus Abonelik', '/site/best-plus-abonelik'],
            ['KVKK', '/site/kvkk'],
        ];

        foreach ($items as $index => [$label, $url]) {
            MenuItem::query()->firstOrCreate(
                ['menu_id' => $menu->id, 'label' => $label],
                ['url' => $url, 'sort_order' => $index, 'is_active' => true],
            );
        }

        $this->seedStaticPages();
    }

    /**
     * Hakkımızda, iletişim ve KVKK sayfalarının doğrulanmış metinleri.
     */
    private function seedStaticPages(): void
    {
        $pages = [
            'hakkimizda' => [
                'hero' => [
                    'variant' => 'page',
                    'eyebrow' => 'Hakkımızda',
                    'heading' => 'Hakkımızda',
                    'subheading' => 'LittClinic Özel Sağlık Hizmetleri & LittBeauty Güzellik Hizmetleri',
                ],
                'rich' => [
                    'heading' => 'LittClinic',
                    'body_html' => '<p>LittClinic Özel Sağlık Hizmetleri ve LittBeauty Güzellik Hizmetleri, Örnek İlçe / Örnek İl\'da <strong>evde ve merkezde</strong> sağlık hizmetleri sunar.</p><p>Hakkımızda metni ve görselleri mevcut sitede yalnızca görsel olarak yer aldığı için işletmeden alınacaktır.</p>',
                    'tone' => 'cream',
                ],
            ],
            'iletisim' => [
                'contact' => [
                    'eyebrow' => 'Mesaj',
                    'heading' => 'Mesaj gönderin',
                    'subheading' => 'Talebinizi iletin; ekibimiz en kısa sürede dönüş yapsın.',
                ],
            ],
            'kvkk' => [
                'hero' => [
                    'variant' => 'page',
                    'eyebrow' => 'Yasal bilgilendirme',
                    'heading' => 'KVKK Aydınlatma ve Ticari İletişim Onayı',
                    'subheading' => 'Kişisel verilerin korunması hakkında bilgilendirme.',
                ],
                'rich' => [
                    'heading' => 'Ticari İletişim Onayı',
                    'body_html' => '<p>Açık rızanız kapsamında şirketlerimizin sunduğu ürün ve hizmetlerin pazarlama süreçlerinin yürütülmesi ve en yüksek faydayı elde etmeniz için planlamalar yapılması, ürün ve hizmetlerimize yönelik size özel imkanların tarafınıza sunulması, tanıtım ve reklam faaliyetlerinin yürütülmesi gibi amaçlarla kişisel verilerinizi işleyebilmekteyiz.</p><p>Verilen izinlerin iptali için 3170217375 V.K. Numaralı şirkete yazılı beyan verilmesi gerekmektedir.</p><p>Tarafıma gönderilecek ticari elektronik iletilere ilişkin yukarıdaki Aydınlatma ve Açık Rıza Metni\'ni okuduğumu ve anladığımı kabul ve beyan ediyorum.</p><p><em>Bu metin mevcut siteden alınmıştır; nihai hukuki metin işletme/hukuk onayından sonra güncellenecektir.</em></p>',
                    'tone' => 'cream',
                ],
            ],
        ];

        foreach ($pages as $slug => $sections) {
            $page = Page::query()->where('slug', $slug)->first();

            if (! $page || $page->sections()->exists()) {
                continue;
            }

            $order = 0;

            foreach ($sections as $type => $content) {
                $page->sections()->create([
                    'type' => $type,
                    'sort_order' => $order++,
                    'is_visible' => true,
                    'content' => $content,
                ]);
            }
        }
    }

    /**
     * Gizlilik ve kullanım koşulları sayfaları için boş iskelet oluşturur.
     * Nihai hukuki metin işletme/hukuk onayı olmadan yazılmaz.
     */
    private function seedLegalRiskPages(): void
    {
        $pages = [
            'gizlilik-politikasi' => 'Gizlilik Politikası',
            'kullanim-kosullari' => 'Kullanım Koşulları',
        ];

        foreach ($pages as $slug => $title) {
            $page = Page::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'title' => $title,
                    'template' => 'legal',
                    'status' => Page::STATUS_PUBLISHED,
                    'published_at' => now(),
                ],
            );

            if ($page->sections()->exists()) {
                continue;
            }

            $page->sections()->createMany([
                [
                    'type' => 'hero',
                    'sort_order' => 0,
                    'is_visible' => true,
                    'content' => [
                        'variant' => 'page',
                        'eyebrow' => 'Yasal bilgilendirme',
                        'heading' => $title,
                        'subheading' => 'Bu metin işletme ve hukuk onayı sonrasında yayınlanacaktır.',
                    ],
                ],
                [
                    'type' => 'rich_text',
                    'sort_order' => 1,
                    'is_visible' => true,
                    'content' => [
                        'heading' => 'Metin durumu',
                        'body_html' => '<p>Bu sayfanın nihai metni işletme ve hukuk onayı sonrasında yayınlanacaktır. Bilgi talepleriniz için <a href="mailto:info@littclinic.example">info@littclinic.example</a> adresinden bize ulaşabilirsiniz.</p>',
                        'tone' => 'cream',
                    ],
                ],
            ]);
        }
    }

    /**
     * @return array<string, ServiceCategory>
     */
    private function seedCategories(): array
    {
        $definitions = [
            ['name' => 'Özel Sağlık', 'slug' => 'ozel-saglik', 'description' => 'Evde veya merkezde sunulan özel sağlık hizmetleri.', 'sort_order' => 1],
            ['name' => 'Online Sağlık', 'slug' => 'online-saglik', 'description' => 'Görüntülü görüşme ve uzaktan destek hizmetleri.', 'sort_order' => 2],
            ['name' => 'Laboratuvar', 'slug' => 'laboratuvar', 'description' => 'Özel laboratuvar testleri ve check-up hizmetleri.', 'sort_order' => 3],
            ['name' => 'LittBeauty', 'slug' => 'littbeauty', 'description' => 'Güzellik, bakım ve kişisel bakım hizmetleri.', 'sort_order' => 4],
        ];

        $result = [];

        foreach ($definitions as $definition) {
            $result[$definition['slug']] = ServiceCategory::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                $definition + ['is_active' => true],
            );
        }

        return $result;
    }

    /**
     * @param  array<string, ServiceCategory>  $categories
     * @return array<string, Service>
     */
    private function seedServices(array $categories): array
    {
        $definitions = [
            // Özel sağlık
            ['category' => 'ozel-saglik', 'code' => 'ozel-online-doktor', 'name' => 'Online Doktor (7/24)', 'short' => 'Online doktor muayenesi ile sağlık sorularınız için uzaktan destek.', 'featured' => true, 'lab' => false],
            ['category' => 'ozel-saglik', 'code' => 'ozel-laboratuvar', 'name' => 'Laboratuvar Hizmeti', 'short' => 'Özel laboratuvar hizmeti; test ve numune süreçleri için bilgi alın.', 'featured' => false, 'lab' => true],
            ['category' => 'ozel-saglik', 'code' => 'ozel-fizik-tedavi', 'name' => 'Profesyonel Fizik Tedavi', 'short' => 'Fizyoterapist eşliğinde planlanan profesyonel fizik tedavi hizmeti.', 'featured' => true, 'lab' => false],
            ['category' => 'ozel-saglik', 'code' => 'ozel-enjeksiyon', 'name' => 'Enjeksiyon Uygulaması', 'short' => 'Uygun koşullarda, sağlık ekibi tarafından uygulanan enjeksiyon hizmeti.', 'featured' => false, 'lab' => false],
            ['category' => 'ozel-saglik', 'code' => 'ozel-serum', 'name' => 'Serum Uygulaması', 'short' => 'Sağlık ekibi tarafından planlanan serum uygulaması.', 'featured' => false, 'lab' => false],
            ['category' => 'ozel-saglik', 'code' => 'ozel-sonda', 'name' => 'Sonda Uygulaması', 'short' => 'Evde veya merkezde sonda uygulaması desteği.', 'featured' => false, 'lab' => false],
            ['category' => 'ozel-saglik', 'code' => 'ozel-pansuman', 'name' => 'Pansuman Hizmeti', 'short' => 'Dikiş alımı dahil pansuman hizmeti.', 'featured' => false, 'lab' => false],
            ['category' => 'ozel-saglik', 'code' => 'ozel-ekg-tansiyon', 'name' => 'EKG ve Tansiyon Takibi', 'short' => 'EKG ve tansiyon takibi hizmeti.', 'featured' => false, 'lab' => false],
            ['category' => 'ozel-saglik', 'code' => 'ozel-lavman', 'name' => 'Lavman Uygulaması', 'short' => 'Sağlık ekibi tarafından uygulanan lavman hizmeti.', 'featured' => false, 'lab' => false],
            ['category' => 'ozel-saglik', 'code' => 'ozel-gelisimsel-terapi', 'name' => 'Gelişimsel Terapi Seansları', 'short' => 'Moxo ve WISC-IV gibi bilimsel testlerle desteklenen gelişimsel terapi seansları.', 'featured' => false, 'lab' => false],

            // Online sağlık
            ['category' => 'online-saglik', 'code' => 'online-diyetisyen', 'name' => 'Diyetisyen Desteği', 'short' => 'Yüz yüze veya online diyetisyen desteği.', 'featured' => true, 'lab' => false],
            ['category' => 'online-saglik', 'code' => 'online-doktor-muayene', 'name' => 'Online Doktor Muayenesi', 'short' => 'Görüntülü görüşme ile online doktor muayenesi.', 'featured' => false, 'lab' => false],
            ['category' => 'online-saglik', 'code' => 'online-klinik-psikolog', 'name' => 'Klinik Psikolog Hizmeti', 'short' => 'Klinik psikolog ile online veya yüz yüze görüşme.', 'featured' => false, 'lab' => false],
            ['category' => 'online-saglik', 'code' => 'online-bolgesel-incelme', 'name' => 'Bölgesel İncelme', 'short' => 'Bölgesel incelme hizmeti hakkında bilgi alın.', 'featured' => false, 'lab' => false],
            ['category' => 'online-saglik', 'code' => 'online-ozel-gorusme', 'name' => 'Özel Görüşme Odası', 'short' => 'Online görüşmeler için özel görüşme odası.', 'featured' => false, 'lab' => false],
            ['category' => 'online-saglik', 'code' => 'online-quantum', 'name' => 'Quantum Analizi', 'short' => 'Quantum analizi hizmeti hakkında bilgi alın.', 'featured' => false, 'lab' => false],

            // Laboratuvar
            ['category' => 'laboratuvar', 'code' => 'lab-gebelik-hormon', 'name' => 'Gebelik ve Hormon Testleri', 'short' => 'Gebelik ve hormon testleri.', 'featured' => false, 'lab' => true],
            ['category' => 'laboratuvar', 'code' => 'lab-alerji', 'name' => 'Detaylı Alerji Testleri', 'short' => 'Detaylı alerji testleri.', 'featured' => false, 'lab' => true],
            ['category' => 'laboratuvar', 'code' => 'lab-gida-intolerans', 'name' => 'Gıda İntolerans Testi', 'short' => 'Gıda intolerans testi.', 'featured' => false, 'lab' => true],
            ['category' => 'laboratuvar', 'code' => 'lab-fetal-dna', 'name' => 'Fetal-DNA ve Özel Genetik Tahliller', 'short' => 'Fetal-DNA ve özel genetik tahliller.', 'featured' => false, 'lab' => true],
            ['category' => 'laboratuvar', 'code' => 'lab-vitamin-mineral', 'name' => 'Detaylı Vitamin ve Mineral Kontrolü', 'short' => 'Detaylı vitamin ve mineral kontrolü.', 'featured' => false, 'lab' => true],
            ['category' => 'laboratuvar', 'code' => 'lab-checkup', 'name' => 'Check-Up', 'short' => 'Check-up hizmeti; kapsam için bize ulaşın.', 'featured' => true, 'lab' => true],

            // LittBeauty
            ['category' => 'littbeauty', 'code' => 'beauty-makeup-sac', 'name' => 'Make-up & Saç Tasarımı', 'short' => 'Make-up ve saç tasarımı hizmeti.', 'featured' => false, 'lab' => false],
            ['category' => 'littbeauty', 'code' => 'beauty-cilt-bakimi', 'name' => 'Cilt Bakımı', 'short' => 'Cilt bakımı hizmeti.', 'featured' => true, 'lab' => false],
            ['category' => 'littbeauty', 'code' => 'beauty-piercing', 'name' => 'Piercing Uygulaması', 'short' => 'Piercing uygulaması hizmeti.', 'featured' => false, 'lab' => false],
        ];

        $result = [];

        foreach ($definitions as $index => $definition) {
            $category = $categories[$definition['category']] ?? null;
            $slug = Str::slug($definition['name']);
            $suffix = 1;
            $candidate = $slug;

            while (Service::query()->where('slug', $candidate)->where('code', '!=', $definition['code'])->exists()) {
                $candidate = $slug.'-'.$suffix++;
            }

            $service = Service::query()->updateOrCreate(
                ['code' => $definition['code']],
                [
                    'category_id' => $category?->id,
                    'slug' => $candidate,
                    'name' => $definition['name'],
                    'short_description' => $definition['short'],
                    'description' => $definition['short'],
                    'full_description' => '<p>'.$definition['short'].'</p><p>Hizmetin kapsamı, uygulanışı ve uygunluğu için ekibimizle iletişime geçebilirsiniz.</p>',
                    'duration_minutes' => 30,
                    'is_bookable' => true,
                    'is_lab_related' => $definition['lab'],
                    'is_active' => true,
                    'is_featured' => $definition['featured'],
                    'sort_order' => ($index + 1) * 10,
                ],
            );

            $result[$definition['code']] = $service;
        }

        return $result;
    }

    private function seedSettings(): void
    {
        $settings = [
            'site.clinic_name' => 'LittClinic',
            'site.phone' => '0224 000 00 00',
            'site.email' => 'info@littclinic.example',
            'site.address' => 'Örnek Mahallesi Örnek Cadde No: 1, Örnek İlçe / Örnek İl',
            'site.appointment_url' => '/site/iletisim',
            'site.appointment_label' => 'Randevu Oluştur',
            'site.whatsapp' => '0500 000 00 01',
            'site.tagline' => 'Özel sağlık, online sağlık, laboratuvar ve güzellik hizmetleri.',
            'site.footer_text' => 'LittClinic Özel Sağlık Hizmetleri & LittBeauty Güzellik Hizmetleri.',
        ];

        foreach ($settings as $key => $value) {
            SiteSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    /**
     * @param  array<string, Service>  $services
     */
    private function seedHome(array $services): void
    {
        $page = Page::query()->where('slug', 'home')->first();

        if (! $page) {
            return;
        }

        $featuredIds = collect([
            $services['ozel-online-doktor'] ?? null,
            $services['ozel-fizik-tedavi'] ?? null,
            $services['online-diyetisyen'] ?? null,
            $services['beauty-cilt-bakimi'] ?? null,
        ])->filter()->map(fn (Service $service) => $service->id)->values()->all();

        $sections = [
            [
                'type' => 'hero',
                'content' => [
                    'variant' => 'cinematic',
                    'heading' => 'Sağlığınız İçin',
                    'accent' => 'Daha İyi Bir Deneyim.',
                    'subheading' => 'Sağlık, danışmanlık ve yaşam kalitesini bir araya getiren bütünsel bir deneyim.',
                    'cta_label' => 'Hizmetlerimizi Keşfedin',
                    'cta_url' => '/site/hizmetler',
                    'secondary_label' => 'Randevu Oluştur',
                    'secondary_url' => '/site/iletisim',
                    'badge_one' => 'Laboratuvar hizmetleri',
                    'badge_two' => 'LittBeauty güzellik',
                    'meta' => [
                        ['value' => 'Evde & merkezde', 'label' => 'Hizmet modeli'],
                        ['value' => '7/24', 'label' => 'Online doktor'],
                        ['value' => 'Örnek İl', 'label' => 'Konum'],
                    ],
                ],
            ],
            [
                'type' => 'statement',
                'content' => [
                    'aside_label' => 'Yaklaşımımız',
                    'aside_value' => 'Bütünsel bakım',
                    'heading' => 'Sağlık, bakım ve güzelliği',
                    'accent' => 'aynı çatı altında buluşturuyoruz.',
                    'footer_text' => 'Evde, merkezde ve online; ihtiyacınıza uygun hizmet modeli.',
                    'footer_link_label' => 'Hakkımızda',
                    'footer_link_url' => '/site/hakkimizda',
                ],
            ],
            [
                'type' => 'categories',
                'content' => [
                    'eyebrow' => 'Hizmet alanları',
                    'heading' => 'Dört alanda bütünsel bakım',
                    'subheading' => 'Özel sağlık, online sağlık, laboratuvar ve LittBeauty güzellik hizmetleri.',
                    'link_label' => 'Tüm hizmetler',
                    'link_url' => '/site/hizmetler',
                ],
            ],
            [
                'type' => 'featured_services',
                'content' => [
                    'eyebrow' => 'Öne çıkanlar',
                    'heading' => 'İhtiyacınıza göre seçilmiş hizmetler',
                    'subheading' => 'Her hizmetin kapsamı ve planlaması için ekibimizle görüşebilirsiniz.',
                    'service_ids' => $featuredIds,
                ],
            ],
            [
                'type' => 'steps',
                'content' => [
                    'eyebrow' => 'Nasıl çalışır',
                    'heading' => 'İlk temastan takibe kadar net bir akış',
                    'subheading' => 'Süreç, ihtiyacınızı anlamak ve size uygun planlamayı birlikte yapmak üzerine kuruludur.',
                    'link_label' => 'Bize ulaşın',
                    'link_url' => '/site/iletisim',
                    'items' => [
                        ['title' => 'İhtiyacınızı belirleyin', 'text' => 'Hizmet alanını ve uygun iletişim kanalını seçin.'],
                        ['title' => 'Bize ulaşın', 'text' => 'Telefon, WhatsApp veya iletişim formu üzerinden talebinizi iletin.'],
                        ['title' => 'Planlamayı yapın', 'text' => 'Ekibimiz hizmet kapsamı ve uygun zamanlama konusunda sizi yönlendirir.'],
                        ['title' => 'Takibi sürdürün', 'text' => 'Süreç boyunca iletişim kanallarımızdan destek alabilirsiniz.'],
                    ],
                ],
            ],
            [
                'type' => 'team',
                'content' => [
                    'eyebrow' => 'Ekip',
                    'heading' => 'Bakımı birlikte tasarlayan uzmanlıklar',
                    'subheading' => 'Hekimler, uzman hemşireler, laborant, fizyoterapistler, diyetisyen, klinik psikolog, çocuk gelişim uzmanı ve make-up artistlerden oluşan ekip.',
                    'members' => [],
                    'disciplines' => [
                        ['name' => 'Hekimler', 'description' => 'Muayene ve tıbbi değerlendirme süreçlerinde.'],
                        ['name' => 'Uzman Hemşireler', 'description' => 'Evde ve merkezde uygulama desteği.'],
                        ['name' => 'Laborant', 'description' => 'Numune ve laboratuvar süreçleri.'],
                        ['name' => 'Fizyoterapistler', 'description' => 'Fizik tedavi planlaması.'],
                        ['name' => 'Diyetisyen', 'description' => 'Yüz yüze veya online beslenme desteği.'],
                        ['name' => 'Klinik Psikolog', 'description' => 'Online veya yüz yüze görüşme.'],
                        ['name' => 'Çocuk Gelişim Uzmanı', 'description' => 'Gelişimsel değerlendirme ve terapi.'],
                        ['name' => 'Make-up Artist', 'description' => 'LittBeauty güzellik hizmetleri.'],
                    ],
                ],
            ],
            [
                'type' => 'membership',
                'content' => [
                    'eyebrow' => 'Üyelik',
                    'heading' => 'Plus ve Best Plus',
                    'subheading' => 'Üyelik koşulları ve güncel ayrıcalıklar için bize ulaşın.',
                    'plans' => [
                        [
                            'name' => 'Plus',
                            'subtitle' => 'Üyelere özel ayrıcalıklı hizmetler.',
                            'price' => 'Üyelere özel',
                            'note' => 'Güncel koşullar için bize ulaşın',
                            'features' => [
                                '7/24 online doktor erişimi',
                                'Enjeksiyon, serum, sonda, pansuman, EKG/tansiyon ve lavman hizmetleri',
                                'Laboratuvar, diyetisyen, klinik psikolog ve check-up hizmetlerinde ayrıcalık',
                                'Cilt bakımı ve piercing hizmetlerinde ayrıcalık',
                            ],
                            'cta_label' => 'Plus hakkında bilgi alın',
                            'cta_url' => '/site/plus-abonelik',
                            'theme' => 'light',
                        ],
                        [
                            'name' => 'Best Plus',
                            'subtitle' => 'Aileniz ve sizin için kapsamlı üyelik.',
                            'price' => 'Üyelere özel',
                            'note' => 'Güncel koşullar için bize ulaşın',
                            'badge' => 'Kapsamlı',
                            'features' => [
                                '7/24 online doktor, enjeksiyon, serum, sonda ve pansuman',
                                'EKG/tansiyon, lavman ve laboratuvar hizmetleri',
                                'Diyetisyen, klinik psikolog ve bölgesel incelme',
                                'Quantum analizi, check-up, cilt bakımı ve piercing',
                            ],
                            'cta_label' => 'Best Plus hakkında bilgi alın',
                            'cta_url' => '/site/best-plus-abonelik',
                            'theme' => 'dark',
                        ],
                    ],
                ],
            ],
            [
                'type' => 'trust',
                'content' => [
                    'eyebrow' => 'Doğrulanmış bilgiler',
                    'heading' => 'LittClinic hakkında',
                    'subheading' => 'Sitede yer alan işletme bilgileri ve hizmet kapsamı.',
                    'items' => [
                        ['value' => 'Evde & merkezde', 'label' => 'Örnek İlçe / Örnek İl\'da hizmet'],
                        ['value' => '7/24', 'label' => 'Online doktor erişimi'],
                        ['value' => 'Laboratuvar', 'label' => 'Özel laboratuvar hizmetleri'],
                        ['value' => 'LittBeauty', 'label' => 'Güzellik ve bakım hizmetleri'],
                    ],
                ],
            ],
            [
                'type' => 'faq',
                'content' => [
                    'eyebrow' => 'S.S.S.',
                    'heading' => 'Sık sorulan sorular',
                    'subheading' => 'Hizmetler ve iletişim hakkında merak edilenler.',
                ],
            ],
            [
                'type' => 'cta',
                'content' => [
                    'eyebrow' => 'İlk adım',
                    'heading' => 'Sağlığınız için ilk adımı atın.',
                    'subheading' => 'Size uygun hizmet ve planlama için ekibimizle iletişime geçin.',
                    'cta_label' => 'Randevunuzu oluşturun',
                    'cta_url' => '/site/iletisim',
                    'secondary_label' => 'Bize ulaşın',
                    'secondary_url' => '/site/iletisim',
                ],
            ],
        ];

        $this->replaceSections($page, $sections, 'Sinematik ana sayfa düzeni');
    }

    private function seedServicesPage(): void
    {
        $page = Page::query()->where('slug', 'hizmetler')->first();

        if (! $page) {
            return;
        }

        $this->replaceSections($page, [
            [
                'type' => 'hero',
                'content' => [
                    'variant' => 'page',
                    'eyebrow' => 'Hizmetler',
                    'heading' => 'Hizmetler',
                    'accent' => '',
                    'subheading' => 'Evde ve merkezde sağlık hizmetleri, online hizmetler, özel laboratuvar ve LittBeauty güzellik hizmetleri.',
                ],
            ],
            [
                'type' => 'categories',
                'content' => [
                    'eyebrow' => 'Alanlar',
                    'heading' => 'Hizmet kategorileri',
                    'subheading' => 'İhtiyacınıza uygun kategoriyi seçerek hizmetleri inceleyin.',
                ],
            ],
            [
                'type' => 'services',
                'content' => [
                    'eyebrow' => 'Katalog',
                    'heading' => 'Tüm hizmetler',
                    'subheading' => 'Hizmet kapsamı ve planlama için ilgili hizmeti inceleyebilirsiniz.',
                    'show_chart' => true,
                    'chart_heading' => 'Hizmet dağılımı',
                    'tone' => 'cream',
                ],
            ],
            [
                'type' => 'cta',
                'content' => [
                    'eyebrow' => 'Bilgi alın',
                    'heading' => 'Hizmetlerimiz hakkında bilgi alın.',
                    'subheading' => 'Ekibimiz size uygun hizmet ve planlama konusunda yardımcı olur.',
                    'cta_label' => 'Bize ulaşın',
                    'cta_url' => '/site/iletisim',
                ],
            ],
        ], 'Sinematik hizmetler sayfası');
    }

    private function seedTeamPage(): void
    {
        $page = Page::query()->where('slug', 'ekip')->first();

        if (! $page) {
            return;
        }

        $this->replaceSections($page, [
            [
                'type' => 'hero',
                'content' => [
                    'variant' => 'page',
                    'eyebrow' => 'Ekip',
                    'heading' => 'Ekip',
                    'subheading' => 'Sağlık ve güzellik hizmetleri ekibimiz.',
                ],
            ],
            [
                'type' => 'team',
                'content' => [
                    'eyebrow' => 'Uzmanlıklar',
                    'heading' => 'Bakımı birlikte tasarlayan ekip',
                    'subheading' => 'Hekimler, uzman hemşireler, laborant, fizyoterapistler, diyetisyen, klinik psikolog, çocuk gelişim uzmanı ve make-up artistlerden oluşan ekip.',
                    'members' => [],
                    'disciplines' => [
                        ['name' => 'Hekimler', 'description' => 'Muayene ve tıbbi değerlendirme süreçlerinde.'],
                        ['name' => 'Uzman Hemşireler', 'description' => 'Evde ve merkezde uygulama desteği.'],
                        ['name' => 'Laborant', 'description' => 'Numune ve laboratuvar süreçleri.'],
                        ['name' => 'Fizyoterapistler', 'description' => 'Fizik tedavi planlaması.'],
                        ['name' => 'Diyetisyen', 'description' => 'Yüz yüze veya online beslenme desteği.'],
                        ['name' => 'Klinik Psikolog', 'description' => 'Online veya yüz yüze görüşme.'],
                        ['name' => 'Çocuk Gelişim Uzmanı', 'description' => 'Gelişimsel değerlendirme ve terapi.'],
                        ['name' => 'Make-up Artist', 'description' => 'LittBeauty güzellik hizmetleri.'],
                    ],
                ],
            ],
            [
                'type' => 'cta',
                'content' => [
                    'eyebrow' => 'Ekibimize katılın',
                    'heading' => 'Birlikte daha iyi bakım.',
                    'subheading' => 'Ekibimize katılmak ve detaylı bilgi almak için bize ulaşın.',
                    'cta_label' => 'İletişime geçin',
                    'cta_url' => '/site/iletisim',
                ],
            ],
        ], 'Sinematik ekip sayfası');
    }

    private function seedMembershipPage(string $slug, string $planName, string $theme): void
    {
        $page = Page::query()->where('slug', $slug)->first();

        if (! $page) {
            return;
        }

        $plan = $planName === 'Plus'
            ? [
                'name' => 'Plus',
                'subtitle' => 'Üyelere özel ayrıcalıklı hizmetler.',
                'price' => 'Üyelere özel',
                'note' => 'Güncel koşullar için bize ulaşın',
                'features' => [
                    '7/24 online doktor erişimi',
                    'Enjeksiyon, serum, sonda, pansuman, EKG/tansiyon ve lavman hizmetleri',
                    'Laboratuvar, diyetisyen, klinik psikolog ve check-up hizmetlerinde ayrıcalık',
                    'Cilt bakımı ve piercing hizmetlerinde ayrıcalık',
                ],
                'cta_label' => 'Bilgi alın',
                'cta_url' => '/site/iletisim',
                'theme' => 'dark',
            ]
            : [
                'name' => 'Best Plus',
                'subtitle' => 'Aileniz ve sizin için kapsamlı üyelik.',
                'price' => 'Üyelere özel',
                'note' => 'Güncel koşullar için bize ulaşın',
                'features' => [
                    '7/24 online doktor, enjeksiyon, serum, sonda ve pansuman',
                    'EKG/tansiyon, lavman ve laboratuvar hizmetleri',
                    'Diyetisyen, klinik psikolog ve bölgesel incelme',
                    'Quantum analizi, check-up, cilt bakımı ve piercing',
                ],
                'cta_label' => 'Bilgi alın',
                'cta_url' => '/site/iletisim',
                'theme' => 'dark',
            ];

        $this->replaceSections($page, [
            [
                'type' => 'hero',
                'content' => [
                    'variant' => 'page',
                    'eyebrow' => 'Üyelik',
                    'heading' => $planName.' Abonelik',
                    'subheading' => $planName === 'Plus'
                        ? 'Üyelerimize özel ayrıcalıklar.'
                        : 'Ailenizin ve sizin için kapsamlı üyelik.',
                ],
            ],
            [
                'type' => 'membership',
                'content' => [
                    'eyebrow' => 'Ayrıcalıklar',
                    'heading' => $planName.' üyeliği',
                    'subheading' => 'Güncel üyelik koşulları ve ayrıcalıklar için bize ulaşın.',
                    'plans' => [$plan],
                ],
            ],
            [
                'type' => 'cta',
                'content' => [
                    'eyebrow' => 'Üyelik',
                    'heading' => 'Size uygun üyeliği birlikte belirleyelim.',
                    'subheading' => 'Güncel koşullar ve puanlama sistemi hakkında bilgi alın.',
                    'cta_label' => 'İletişime geçin',
                    'cta_url' => '/site/iletisim',
                ],
            ],
        ], 'Sinematik üyelik sayfası');
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     */
    private function replaceSections(Page $page, array $sections, string $note): void
    {
        $page->loadMissing('sections', 'seo');

        PageRevision::query()->create([
            'page_id' => $page->id,
            'note' => 'Önceki düzen: '.$note,
            'data' => [
                'page' => $page->only(['slug', 'title', 'template', 'status', 'published_at']),
                'sections' => $page->sections->map(fn ($section) => [
                    'type' => $section->type,
                    'sort_order' => $section->sort_order,
                    'is_visible' => $section->is_visible,
                    'content' => $section->content,
                ])->all(),
                'seo' => $page->seo ? $page->seo->only(['title', 'description', 'canonical', 'og_image_media_id']) : [],
            ],
        ]);

        $page->sections()->delete();

        foreach (array_values($sections) as $index => $section) {
            $page->sections()->create([
                'type' => $section['type'],
                'sort_order' => $index,
                'is_visible' => true,
                'content' => $section['content'],
            ]);
        }
    }
}
