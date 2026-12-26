<?php

namespace Tests\Feature\Modules\Cms;

use App\Modules\Cms\Models\MediaAsset;
use App\Modules\Cms\Models\Page;
use App\Modules\Cms\Models\SiteSetting;
use App\Modules\Cms\Services\PublicSiteService;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\ServiceCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sinematik kurumsal site: hizmet/kategori detay rotaları, sitemap ve
 * yeni CMS bölümlerinin herkese açık render'ı.
 */
class PublicSiteExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_detail_and_category_pages_are_public(): void
    {
        $category = ServiceCategory::query()->create([
            'name' => 'Özel Sağlık',
            'slug' => 'ozel-saglik',
            'description' => 'Evde ve merkezde hizmetler.',
            'is_active' => true,
        ]);

        $service = Service::query()->create([
            'category_id' => $category->id,
            'code' => 'WEB-001',
            'slug' => 'online-doktor',
            'name' => 'Online Doktor',
            'short_description' => 'Online doktor muayenesi.',
            'full_description' => '<p>Online doktor muayenesi.</p>',
            'duration_minutes' => 30,
            'is_active' => true,
        ]);

        $this->get('/site/hizmet/'.$service->slug)
            ->assertOk()
            ->assertSee('Online Doktor')
            ->assertSee('Online doktor muayenesi.');

        $this->get('/site/kategori/'.$category->slug)
            ->assertOk()
            ->assertSee('Özel Sağlık')
            ->assertSee('Online Doktor');
    }

    public function test_sitemap_lists_pages_services_and_categories(): void
    {
        $category = ServiceCategory::query()->create([
            'name' => 'Laboratuvar',
            'slug' => 'laboratuvar',
            'is_active' => true,
        ]);

        $service = Service::query()->create([
            'category_id' => $category->id,
            'code' => 'WEB-002',
            'slug' => 'check-up',
            'name' => 'Check-Up',
            'duration_minutes' => 30,
            'is_active' => true,
        ]);

        Page::query()->create([
            'slug' => 'home',
            'title' => 'Ana Sayfa',
            'template' => 'home',
            'status' => Page::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);

        $response = $this->get('/site/sitemap.xml');

        $response->assertOk()
            ->assertHeader('content-type', 'application/xml; charset=UTF-8')
            ->assertSee('/site/hizmet/'.$service->slug, false)
            ->assertSee('/site/kategori/'.$category->slug, false);
    }

    public function test_draft_page_can_be_previewed_with_signed_url_only(): void
    {
        $this->actingAsRole('content_manager');

        $page = $this->postJson('/api/v1/cms/pages', [
            'title' => 'Taslak Deneyim',
            'slug' => 'taslak-deneyim',
            'template' => 'default',
            'sections' => [
                ['type' => 'rich_text', 'content' => ['heading' => 'Taslak içerik', 'body_html' => '<p>Önizleme metni.</p>']],
            ],
        ])->assertCreated()->json('data');

        $this->get('/site/taslak-deneyim')->assertNotFound();

        $this->get($page['draft_preview_url'])
            ->assertOk()
            ->assertSee('Taslak içerik')
            ->assertSee('Önizleme metni.');

        $this->get($page['draft_preview_url'].'&tampered=1')->assertForbidden();
    }

    public function test_cinematic_sections_render_from_cms_content(): void
    {
        $this->actingAsRole('content_manager');

        $page = $this->postJson('/api/v1/cms/pages', [
            'title' => 'Deneyim',
            'slug' => 'deneyim',
            'template' => 'default',
            'sections' => [
                ['type' => 'statement', 'content' => ['heading' => 'Bütünsel bakım', 'accent' => 'tek çatı altında.']],
                [
                    'type' => 'membership',
                    'content' => [
                        'heading' => 'Üyelik planları',
                        'plans' => [[
                            'name' => 'Plus',
                            'price' => 'Bilgi alın',
                            'features' => ['Online doktor erişimi'],
                            'theme' => 'dark',
                        ]],
                    ],
                ],
            ],
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/cms/pages/{$page['id']}/publish")->assertOk();

        $this->get('/site/deneyim')
            ->assertOk()
            ->assertSee('Bütünsel bakım')
            ->assertSee('Üyelik planları')
            ->assertSee('Plus')
            ->assertSee('Online doktor erişimi');
    }

    public function test_imported_legacy_services_stay_out_of_public_site(): void
    {
        $legacyCategory = ServiceCategory::query()->create([
            'name' => 'Eski Sistemden Aktarılan Hizmetler',
            'slug' => 'eski-sistem-hizmetleri',
            'is_active' => true,
        ]);

        Service::query()->create([
            'category_id' => $legacyCategory->id,
            'code' => 'B44-eski',
            'slug' => 'eski-hizmet',
            'name' => 'Eski Hizmet',
            'duration_minutes' => 30,
            'is_active' => true,
            'is_featured' => true,
        ]);

        $publicCategory = ServiceCategory::query()->create([
            'name' => 'Özel Sağlık',
            'slug' => 'ozel-saglik',
            'is_active' => true,
        ]);

        Service::query()->create([
            'category_id' => $publicCategory->id,
            'code' => 'WEB-003',
            'slug' => 'public-hizmet',
            'name' => 'Public Hizmet',
            'duration_minutes' => 30,
            'is_active' => true,
            'is_featured' => true,
        ]);

        $site = app(PublicSiteService::class);

        $serviceNames = $site->services()->pluck('name')->all();
        $this->assertContains('Public Hizmet', $serviceNames);
        $this->assertNotContains('Eski Hizmet', $serviceNames);

        $this->assertCount(1, $site->featuredServices());
        $this->assertNull($site->serviceBySlug('eski-hizmet'));
        $this->assertNull($site->categoryBySlug('eski-sistem-hizmetleri'));
        $this->assertNotContains('Eski Sistemden Aktarılan Hizmetler', $site->categories()->pluck('name')->all());

        $this->get('/site/hizmet/eski-hizmet')->assertNotFound();
    }

    public function test_branding_endpoint_returns_logo_and_clinic_name(): void
    {
        SiteSetting::set('site.clinic_name', 'LittClinic Klinik');
        SiteSetting::set('site.logo_header', 'http://example.test/logo.png');

        $this->getJson('/api/v1/site/branding')
            ->assertOk()
            ->assertJsonPath('data.clinic_name', 'LittClinic Klinik')
            ->assertJsonPath('data.logo_header', 'http://example.test/logo.png');
    }

    public function test_localhost_media_urls_are_rendered_host_relative_for_any_port(): void
    {
        SiteSetting::set('site.logo_header', 'http://localhost:8000/storage/media/logo.png');
        SiteSetting::set('site.favicon', 'http://127.0.0.1:8000/storage/media/favicon.png');
        SiteSetting::set('site.og_image', 'http://localhost:9000/storage/media/og.png');

        $this->getJson('/api/v1/site/branding')
            ->assertOk()
            ->assertJsonPath('data.logo_header', '/storage/media/logo.png')
            ->assertJsonPath('data.favicon', '/storage/media/favicon.png');

        $settings = app(PublicSiteService::class)->settings();

        $this->assertSame('/storage/media/logo.png', $settings['site.logo_header']);
        $this->assertSame('/storage/media/og.png', $settings['site.og_image']);

        $page = Page::query()->create([
            'slug' => 'test-media',
            'title' => 'Medya',
            'template' => 'default',
            'status' => 'published',
        ]);

        $this->get('/site/'.$page->slug)
            ->assertOk()
            ->assertSee('/storage/media/logo.png', false)
            ->assertDontSee('localhost:8000/storage', false);
    }

    public function test_appointment_ctas_link_to_whatsapp_with_country_code(): void
    {
        SiteSetting::set('site.whatsapp', '0500 000 00 01');

        $category = ServiceCategory::query()->create([
            'name' => 'Özel Sağlık',
            'slug' => 'ozel-saglik',
            'is_active' => true,
        ]);

        $service = Service::query()->create([
            'category_id' => $category->id,
            'code' => 'WEB-004',
            'slug' => 'randevulu-hizmet',
            'name' => 'Randevulu Hizmet',
            'duration_minutes' => 30,
            'is_active' => true,
        ]);

        $this->get('/site/hizmet/'.$service->slug)
            ->assertOk()
            ->assertSee('https://wa.me/905000000001', false)
            ->assertDontSee('wa.me/05000000001', false);

        $this->get('/site/kategori/'.$category->slug)
            ->assertOk()
            ->assertSee('https://wa.me/905000000001', false)
            ->assertDontSee('wa.me/05000000001', false);
    }

    public function test_media_images_render_on_featured_cards_service_and_category_pages(): void
    {
        $category = ServiceCategory::query()->create([
            'name' => 'LittBeauty',
            'slug' => 'littbeauty',
            'image' => '/storage/media/category.jpg',
            'is_active' => true,
        ]);

        Service::query()->create([
            'category_id' => $category->id,
            'code' => 'WEB-010',
            'slug' => 'cilt-bakimi',
            'name' => 'Cilt Bakımı',
            'featured_image' => '/storage/media/service-cover.jpg',
            'gallery' => ['/storage/media/gallery-1.jpg', '/storage/media/gallery-2.jpg'],
            'duration_minutes' => 45,
            'is_active' => true,
            'is_featured' => true,
        ]);

        $page = Page::query()->create([
            'slug' => 'medya-test',
            'title' => 'Medya Test',
            'template' => 'default',
            'status' => Page::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);

        $page->sections()->create([
            'type' => 'hero',
            'sort_order' => 0,
            'is_visible' => true,
            'content' => [
                'variant' => 'compact',
                'heading' => 'Medya Test',
                'image' => '/storage/media/hero.jpg',
                'image_alt' => 'Klinik iç görünüm',
            ],
        ]);

        $page->sections()->create([
            'type' => 'categories',
            'sort_order' => 1,
            'is_visible' => true,
            'content' => ['heading' => 'Hizmet alanlarımız'],
        ]);

        $page->sections()->create([
            'type' => 'featured_services',
            'sort_order' => 2,
            'is_visible' => true,
            'content' => ['heading' => 'Öne çıkan hizmetler'],
        ]);

        $this->get('/site/medya-test')
            ->assertOk()
            ->assertSee('page-hero-photo', false)
            ->assertSee('/storage/media/hero.jpg', false)
            ->assertSee('featured-card-photo', false)
            ->assertSee('featured-card--wide has-photo', false)
            ->assertSee('category-row--has-image', false)
            ->assertSee('/storage/media/service-cover.jpg', false)
            ->assertSee('/storage/media/category.jpg', false);

        $this->get('/site/hizmet/cilt-bakimi')
            ->assertOk()
            ->assertSee('service-featured', false)
            ->assertSee('/storage/media/service-cover.jpg', false)
            ->assertSee('/storage/media/gallery-1.jpg', false);

        $this->get('/site/kategori/'.$category->slug)
            ->assertOk()
            ->assertSee('category-cover', false)
            ->assertSee('/storage/media/category.jpg', false);
    }

    public function test_page_seo_og_image_is_returned_and_preserved_on_save(): void
    {
        $this->actingAsRole('content_manager');

        $media = MediaAsset::query()->create([
            'name' => 'og.png',
            'disk' => 'public',
            'path' => 'media/2026/12/og.png',
            'mime' => 'image/png',
            'size' => 1234,
        ]);

        $page = $this->postJson('/api/v1/cms/pages', [
            'title' => 'Paylaşım',
            'slug' => 'paylasim',
            'seo' => ['title' => 'Paylaşım', 'description' => 'Önizleme', 'og_image_media_id' => $media->id],
            'sections' => [
                ['type' => 'rich_text', 'content' => ['heading' => 'Merhaba']],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.seo.og_image_media_id', $media->id)
            ->assertJsonPath('data.seo.og_image_url', $media->url())
            ->json('data');

        $this->patchJson('/api/v1/cms/pages/'.$page['id'], [
            'seo' => [
                'title' => 'Paylaşım 2',
                'description' => 'Önizleme 2',
                'canonical' => null,
                'og_image_media_id' => $page['seo']['og_image_media_id'],
            ],
        ])->assertOk()
            ->assertJsonPath('data.seo.title', 'Paylaşım 2')
            ->assertJsonPath('data.seo.og_image_media_id', $media->id)
            ->assertJsonPath('data.seo.og_image_url', $media->url());
    }

    public function test_settings_payload_includes_og_image_key(): void
    {
        $this->actingAsRole('business_admin');

        $this->getJson('/api/v1/cms/settings')
            ->assertOk()
            ->assertJsonStructure(['data', 'defaults' => ['site.og_image']]);
    }
}
