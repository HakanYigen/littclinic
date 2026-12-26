<?php

namespace App\Modules\Cms\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Cms\Models\Page;
use App\Modules\Cms\Models\PageRevision;
use App\Modules\Cms\Models\PageSection;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sayfa/blok yönetimi: taslak, yayın, zamanlanmış yayın, sürüm geçmişi ve
 * geri yükleme. Her değişiklik anlık görüntü (revision) üretir.
 */
class CmsPageService
{
    public function __construct(
        private readonly HtmlSanitizer $sanitizer,
        private readonly AuditService $audit,
    ) {}

    public function create(array $data, User $actor): Page
    {
        return DB::transaction(function () use ($data, $actor): Page {
            $page = Page::query()->create([
                'slug' => $this->normalizeSlug($data['slug']),
                'title' => $data['title'],
                'template' => $data['template'] ?? 'default',
                'status' => Page::STATUS_DRAFT,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->syncSections($page, $data['sections'] ?? []);
            $this->syncSeo($page, $data['seo'] ?? []);

            $this->snapshot($page, $actor, 'Oluşturuldu');

            $this->audit->record('cms.page.create', $page, ['slug' => $page->slug], actor: $actor);

            return $page->fresh(['sections', 'seo']);
        });
    }

    public function update(Page $page, array $data, User $actor): Page
    {
        return DB::transaction(function () use ($page, $data, $actor): Page {
            $page->fill([
                'slug' => isset($data['slug']) ? $this->normalizeSlug($data['slug']) : $page->slug,
                'title' => $data['title'] ?? $page->title,
                'template' => $data['template'] ?? $page->template,
                'updated_by' => $actor->id,
            ])->save();

            if (array_key_exists('sections', $data)) {
                $this->syncSections($page, $data['sections']);
            }

            if (array_key_exists('seo', $data)) {
                $this->syncSeo($page, $data['seo']);
            }

            $this->snapshot($page->fresh(['sections', 'seo']), $actor, 'Güncellendi');

            $this->audit->record('cms.page.update', $page, ['slug' => $page->slug], actor: $actor);

            return $page->fresh(['sections', 'seo']);
        });
    }

    public function publish(Page $page, ?string $publishedAt, User $actor): Page
    {
        $at = $publishedAt ? CarbonImmutable::parse($publishedAt) : CarbonImmutable::now();

        $page->forceFill([
            'status' => $at->isFuture() ? Page::STATUS_SCHEDULED : Page::STATUS_PUBLISHED,
            'published_at' => $at,
            'updated_by' => $actor->id,
        ])->save();

        $this->snapshot($page, $actor, 'Yayınlandı');
        $this->audit->record('cms.page.publish', $page, ['published_at' => $at->toIso8601String()], actor: $actor);

        return $page->fresh(['sections', 'seo']);
    }

    public function unpublish(Page $page, User $actor): Page
    {
        $page->forceFill([
            'status' => Page::STATUS_DRAFT,
            'published_at' => null,
            'updated_by' => $actor->id,
        ])->save();

        $this->snapshot($page, $actor, 'Yayından alındı');
        $this->audit->record('cms.page.unpublish', $page, [], actor: $actor);

        return $page->fresh(['sections', 'seo']);
    }

    public function restoreRevision(Page $page, PageRevision $revision, User $actor): Page
    {
        $data = $revision->data;

        return DB::transaction(function () use ($page, $data, $revision, $actor): Page {
            $page->fill([
                'slug' => $data['page']['slug'] ?? $page->slug,
                'title' => $data['page']['title'] ?? $page->title,
                'template' => $data['page']['template'] ?? $page->template,
                'updated_by' => $actor->id,
            ])->save();

            $this->syncSections($page, $data['sections'] ?? []);
            $this->syncSeo($page, $data['seo'] ?? []);

            $this->snapshot($page->fresh(['sections', 'seo']), $actor, 'Sürüm #'.$revision->id.' geri yüklendi');
            $this->audit->record('cms.page.restore', $page, ['revision_id' => $revision->id], actor: $actor);

            return $page->fresh(['sections', 'seo']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     */
    private function syncSections(Page $page, array $sections): void
    {
        $page->sections()->delete();

        foreach (array_values($sections) as $index => $section) {
            $page->sections()->create([
                'type' => (string) ($section['type'] ?? 'rich_text'),
                'sort_order' => (int) ($section['sort_order'] ?? $index),
                'is_visible' => (bool) ($section['is_visible'] ?? true),
                'content' => $this->sanitizeContent((array) ($section['content'] ?? [])),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private function sanitizeContent(array $content): array
    {
        foreach ($content as $key => $value) {
            if (is_array($value)) {
                $content[$key] = $this->sanitizeContent($value);

                continue;
            }

            if (is_string($value) && (str_ends_with($key, '_html') || $key === 'body')) {
                $content[$key] = $this->sanitizer->clean($value);
            } elseif (is_string($value)) {
                $content[$key] = $this->sanitizer->plain($value, 2000);
            }
        }

        return $content;
    }

    /**
     * @param  array<string, mixed>  $seo
     */
    private function syncSeo(Page $page, array $seo): void
    {
        if ($seo === []) {
            return;
        }

        $page->seo()->updateOrCreate([], [
            'title' => $seo['title'] ?? null,
            'description' => $seo['description'] ?? null,
            'canonical' => $seo['canonical'] ?? null,
            'og_image_media_id' => $seo['og_image_media_id'] ?? null,
        ]);
    }

    private function snapshot(Page $page, User $actor, string $note): void
    {
        $page->loadMissing(['sections', 'seo']);

        PageRevision::query()->create([
            'page_id' => $page->id,
            'note' => $note,
            'created_by' => $actor->id,
            'data' => [
                'page' => $page->only(['slug', 'title', 'template', 'status', 'published_at']),
                'sections' => PageSection::query()
                    ->where('page_id', $page->id)
                    ->orderBy('sort_order')
                    ->get()
                    ->map(fn (PageSection $section) => [
                        'type' => $section->type,
                        'sort_order' => $section->sort_order,
                        'is_visible' => $section->is_visible,
                        'content' => $section->content,
                    ])
                    ->all(),
                'seo' => $page->seo ? $page->seo->only(['title', 'description', 'canonical', 'og_image_media_id']) : [],
            ],
        ]);
    }

    private function normalizeSlug(string $slug): string
    {
        $slug = trim($slug);

        return trim($slug, '/');
    }
}
