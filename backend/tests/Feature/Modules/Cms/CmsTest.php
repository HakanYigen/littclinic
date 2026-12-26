<?php

namespace Tests\Feature\Modules\Cms;

use App\Modules\Cms\Models\ContactMessage;
use App\Modules\Cms\Models\MediaAsset;
use App\Modules\Cms\Models\Page;
use App\Modules\Cms\Models\PageRevision;
use App\Modules\Cms\Models\Redirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * FAZ 9 kabul testleri: taslak/yayın/zamanlanmış, sürüm geçmişi + geri yükleme,
 * sanitize, menü, medya, iletişim formu, 301 yönlendirme, yetkiler,
 * ayarlar ve bloklar.
 */
class CmsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function createPage(array $overrides = []): array
    {
        $this->actingAsRole('content_manager');

        return $this->postJson('/api/v1/cms/pages', array_merge([
            'title' => 'Ana Sayfa',
            'slug' => 'home',
            'template' => 'home',
            'sections' => [
                ['type' => 'hero', 'content' => ['heading' => 'LittClinic', 'subheading' => 'Sağlık merkezi']],
            ],
            'seo' => ['title' => 'LittClinic Ana Sayfa', 'description' => 'Açıklama metni'],
        ], $overrides))->assertCreated()->json('data');
    }

    private function publish(int $pageId, ?string $publishedAt = null): void
    {
        $this->postJson("/api/v1/cms/pages/{$pageId}/publish", $publishedAt ? ['published_at' => $publishedAt] : [])
            ->assertOk();
    }

    public function test_page_is_created_as_draft_with_sections(): void
    {
        $page = $this->createPage();

        $this->assertSame('draft', $page['status']);
        $this->assertCount(1, $page['sections']);
        $this->assertSame('hero', $page['sections'][0]['type']);
        $this->assertSame('/site/home', $page['preview_url']);
    }

    public function test_page_can_be_deleted_with_authorization(): void
    {
        $page = $this->createPage(['slug' => 'silinecek-sayfa', 'title' => 'Silinecek']);

        $this->deleteJson("/api/v1/cms/pages/{$page['id']}")->assertOk();

        $this->assertDatabaseMissing('pages', ['id' => $page['id']]);
        $this->assertDatabaseMissing('seo_metadata', ['seoable_type' => Page::class, 'seoable_id' => $page['id']]);
        $this->get('/site/silinecek-sayfa')->assertNotFound();
    }

    public function test_deleting_page_releases_its_og_image_media(): void
    {
        Storage::fake('public');
        $this->actingAsRole('content_manager');

        $media = MediaAsset::query()->create([
            'name' => 'og.png',
            'disk' => 'public',
            'path' => 'media/2026/12/og.png',
            'mime' => 'image/png',
            'size' => 1234,
        ]);

        $page = $this->postJson('/api/v1/cms/pages', [
            'title' => 'Silinecek SEO',
            'slug' => 'silinecek-seo',
            'seo' => ['title' => 'Silinecek SEO', 'og_image_media_id' => $media->id],
            'sections' => [['type' => 'rich_text', 'content' => ['heading' => 'Merhaba']]],
        ])->assertCreated()->json('data');

        $this->deleteJson('/api/v1/cms/pages/'.$page['id'])->assertOk();

        $this->assertDatabaseMissing('seo_metadata', ['seoable_type' => Page::class, 'seoable_id' => $page['id']]);
        $this->deleteJson('/api/v1/cms/media/'.$media->id)->assertOk();
        $this->assertDatabaseMissing('media_library', ['id' => $media->id]);
    }

    public function test_slug_must_be_unique(): void
    {
        $this->createPage();

        $this->actingAsRole('content_manager');

        $this->postJson('/api/v1/cms/pages', [
            'title' => 'İkinci',
            'slug' => 'home',
        ])->assertUnprocessable();
    }

    public function test_draft_page_is_not_public_until_published(): void
    {
        $page = $this->createPage();

        $this->get('/site/home')->assertNotFound();

        $this->publish($page['id']);

        $this->get('/site/home')
            ->assertOk()
            ->assertSee('LittClinic')
            ->assertSee('Sağlık merkezi')
            ->assertSee('<title>LittClinic Ana Sayfa</title>', false)
            ->assertSee('Açıklama metni');
    }

    public function test_scheduled_page_becomes_public_at_publish_time(): void
    {
        $page = $this->createPage(['slug' => 'zamanli']);

        $this->publish($page['id'], now()->addDays(2)->toIso8601String());

        $this->assertSame('scheduled', Page::query()->findOrFail($page['id'])->status);

        $this->get('/site/zamanli')->assertNotFound();

        $this->travel(3)->days();

        $this->get('/site/zamanli')->assertOk();
    }

    public function test_revision_history_and_restore(): void
    {
        $page = $this->createPage();

        $this->actingAsRole('content_manager');

        $this->patchJson("/api/v1/cms/pages/{$page['id']}", [
            'title' => 'Değişmiş Başlık',
            'sections' => [
                ['type' => 'rich_text', 'content' => ['heading' => 'Yeni bölüm', 'body_html' => '<p>Yeni içerik</p>']],
            ],
        ])->assertOk();

        $revisions = $this->getJson("/api/v1/cms/pages/{$page['id']}/revisions")->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(2, count($revisions));

        $oldest = PageRevision::query()->where('page_id', $page['id'])->oldest('id')->firstOrFail();

        $this->postJson("/api/v1/cms/pages/{$page['id']}/revisions/{$oldest->id}/restore")->assertOk();

        $restored = Page::query()->findOrFail($page['id']);
        $this->assertSame('Ana Sayfa', $restored->title);
        $this->assertSame('hero', $restored->sections()->first()->type);
    }

    public function test_user_html_is_sanitized(): void
    {
        $page = $this->createPage([
            'slug' => 'guvenlik',
            'sections' => [
                [
                    'type' => 'rich_text',
                    'content' => [
                        'heading' => 'Güvenlik',
                        'body_html' => '<p onclick="steal()">Merhaba<script>alert(1)</script><a href="javascript:alert(2)">link</a><img src="x" onerror="alert(3)"></p>',
                    ],
                ],
            ],
        ]);

        $body = $page['sections'][0]['content']['body_html'];

        $this->assertStringNotContainsString('<script', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('onerror', $body);
        $this->assertStringNotContainsString('javascript:', $body);
        $this->assertStringContainsString('Merhaba', $body);

        $this->publish($page['id']);

        $html = $this->get('/site/guvenlik')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('javascript:alert', $html);
    }

    public function test_menu_item_resolves_to_page_url(): void
    {
        $page = $this->createPage();

        $this->actingAsRole('content_manager');

        $menu = $this->postJson('/api/v1/cms/menus', ['code' => 'main', 'name' => 'Ana Menü'])->assertCreated()->json('data');

        $this->postJson("/api/v1/cms/menus/{$menu['id']}/items", [
            'label' => 'Ana Sayfa',
            'page_id' => $page['id'],
        ])->assertCreated()->assertJsonPath('data.resolved_url', '/site/home');

        $this->publish($page['id']);

        $this->get('/site/home')->assertOk()->assertSee('Ana Sayfa');
    }

    public function test_media_upload_goes_to_public_disk(): void
    {
        Storage::fake('public');

        $this->actingAsRole('content_manager');

        $this->post('/api/v1/cms/media', [
            'file' => UploadedFile::fake()->image('logo.png'),
            'alt_text' => 'LittClinic logosu',
        ])->assertCreated();

        $this->assertDatabaseHas('media_library', [
            'alt_text' => 'LittClinic logosu',
            'disk' => 'public',
        ]);

        $media = MediaAsset::query()->firstOrFail();
        Storage::disk('public')->assertExists($media->path);
    }

    public function test_contact_form_saves_message_and_honeypot_blocks_bots(): void
    {
        $this->post('/site/contact', [
            'name' => 'Ayşe Yılmaz',
            'email' => 'ayse@example.com',
            'phone' => '0532 111 22 33',
            'message' => 'Randevu almak istiyorum.',
        ])->assertRedirect();

        $this->assertDatabaseHas('contact_messages', [
            'name' => 'Ayşe Yılmaz',
            'email' => 'ayse@example.com',
            'status' => 'new',
        ]);

        $count = ContactMessage::query()->count();

        // Honeypot dolu → sessizce yutulur, kayıt oluşmaz
        $this->post('/site/contact', [
            'name' => 'Bot',
            'email' => 'bot@example.com',
            'message' => 'spam',
            'website' => 'http://spam.example',
        ])->assertRedirect();

        $this->assertSame($count, ContactMessage::query()->count());
    }

    public function test_redirect_301_works_and_counts_hits(): void
    {
        $page = $this->createPage();
        $this->publish($page['id']);

        $this->actingAsRole('content_manager');

        $this->postJson('/api/v1/cms/redirects', [
            'from_path' => '/eski-hizmetler',
            'to_path' => '/site/home',
            'status_code' => 301,
        ])->assertCreated();

        $this->get('/site/eski-hizmetler')->assertRedirect('/site/home');

        $this->assertSame(1, Redirect::query()->firstOrFail()->hits);
    }

    public function test_settings_are_permissioned_and_visible_on_site(): void
    {
        $page = $this->createPage();
        $this->publish($page['id']);

        $this->actingAsRole('content_manager');
        $this->getJson('/api/v1/cms/settings')->assertForbidden();

        $this->actingAsRole('business_admin');
        $this->patchJson('/api/v1/cms/settings', [
            'settings' => [
                'site.phone' => '0212 000 00 00',
                'site.logo_header' => '/storage/media/header-logo.png',
                'site.logo_footer' => '/storage/media/footer-logo.png',
                'site.favicon' => '/storage/media/favicon.png',
            ],
        ])->assertOk();

        $this->get('/site/home')
            ->assertOk()
            ->assertSee('0212 000 00 00')
            ->assertSee('/storage/media/header-logo.png', false)
            ->assertSee('/storage/media/footer-logo.png', false)
            ->assertSee('/storage/media/favicon.png', false);
    }

    public function test_faq_block_renders_on_public_faq_section(): void
    {
        $this->actingAsRole('content_manager');

        $this->postJson('/api/v1/cms/blocks/faq', [
            'question' => 'Randevu nasıl alınır?',
            'answer' => 'Telefonla veya yerinde.',
        ])->assertCreated();

        $page = $this->createPage([
            'slug' => 'sss',
            'sections' => [['type' => 'faq', 'content' => ['heading' => 'Sorular']]],
        ]);

        $this->publish($page['id']);

        $this->get('/site/sss')
            ->assertOk()
            ->assertSee('Randevu nasıl alınır?')
            ->assertSee('Telefonla veya yerinde.');
    }

    public function test_cms_permissions(): void
    {
        $this->actingAsRole('staff');
        $this->getJson('/api/v1/cms/pages')->assertForbidden();

        $this->actingAsRole('content_manager');
        $this->getJson('/api/v1/cms/pages')->assertOk();

        $this->actingAsRole('reception');
        $this->postJson('/api/v1/cms/pages', ['title' => 'X', 'slug' => 'x'])->assertForbidden();
    }

    public function test_contact_messages_are_listed_and_status_updated(): void
    {
        $message = ContactMessage::query()->create([
            'name' => 'Hasta',
            'email' => 'h@example.com',
            'message' => 'Merhaba',
            'status' => 'new',
        ]);

        $this->actingAsRole('content_manager');

        $this->getJson('/api/v1/cms/contact-messages')->assertOk()->assertJsonCount(1, 'data');

        $this->patchJson("/api/v1/cms/contact-messages/{$message->id}", ['status' => 'read'])
            ->assertOk()
            ->assertJsonPath('data.status', 'read');
    }
}
