<?php

namespace App\Modules\Cms\Http\Controllers;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Cms\Http\Requests\CmsPageStoreRequest;
use App\Modules\Cms\Http\Requests\CmsPageUpdateRequest;
use App\Modules\Cms\Models\Page;
use App\Modules\Cms\Models\PageRevision;
use App\Modules\Cms\Services\CmsPageService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\URL;

class CmsPageController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly CmsPageService $pages) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $pages = Page::query()
            ->withCount('sections')
            ->with('seo')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $pages->map(fn (Page $page) => $this->summary($page))]);
    }

    public function store(CmsPageStoreRequest $request): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $page = $this->pages->create($request->validated(), $request->user());

        return response()->json(['data' => $this->detail($page)], 201);
    }

    public function show(Request $request, Page $page): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        return response()->json(['data' => $this->detail($page->load(['sections', 'seo']))]);
    }

    public function update(CmsPageUpdateRequest $request, Page $page): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $page = $this->pages->update($page, $request->validated(), $request->user());

        return response()->json(['data' => $this->detail($page)]);
    }

    public function destroy(Request $request, Page $page, AuditService $audit): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $slug = $page->slug;
        $page->seo()->delete();
        $page->delete();

        $audit->record('cms.page.delete', metadata: ['slug' => $slug], actor: $request->user());

        return response()->json(['message' => 'Sayfa silindi.']);
    }

    public function publish(Request $request, Page $page): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $data = $request->validate(['published_at' => ['nullable', 'date']]);

        $page = $this->pages->publish($page, $data['published_at'] ?? null, $request->user());

        return response()->json(['data' => $this->detail($page)]);
    }

    public function unpublish(Request $request, Page $page): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        return response()->json(['data' => $this->detail($this->pages->unpublish($page, $request->user()))]);
    }

    public function revisions(Request $request, Page $page): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $revisions = $page->revisions()->with('creator:id,name')->limit(50)->get();

        return response()->json([
            'data' => $revisions->map(fn (PageRevision $revision) => [
                'id' => $revision->id,
                'note' => $revision->note,
                'created_by' => $revision->creator?->name,
                'created_at' => $revision->created_at?->toIso8601String(),
                'title' => $revision->data['page']['title'] ?? null,
                'section_count' => count($revision->data['sections'] ?? []),
            ]),
        ]);
    }

    public function restoreRevision(Request $request, Page $page, PageRevision $revision): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        abort_unless($revision->page_id === $page->id, 404);

        return response()->json(['data' => $this->detail($this->pages->restoreRevision($page, $revision, $request->user()))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Page $page): array
    {
        return [
            'id' => $page->id,
            'title' => $page->title,
            'slug' => $page->slug,
            'template' => $page->template,
            'status' => $page->status,
            'published_at' => $page->published_at?->toIso8601String(),
            'section_count' => $page->sections_count ?? $page->sections()->count(),
            'seo_title' => $page->seo?->title,
            'updated_at' => $page->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(Page $page): array
    {
        $page->loadMissing(['seo.ogImage']);
        $prefix = trim((string) config('cms.public_prefix'), '/');

        return $this->summary($page) + [
            'preview_url' => '/'.($prefix !== '' ? $prefix.'/' : '').$page->slug,
            'draft_preview_url' => URL::temporarySignedRoute(
                'site.preview',
                now()->addHours(24),
                ['page' => $page->id],
            ),
            'seo' => $page->seo ? [
                'title' => $page->seo->title,
                'description' => $page->seo->description,
                'canonical' => $page->seo->canonical,
                'og_image_media_id' => $page->seo->og_image_media_id,
                'og_image_url' => $page->seo->ogImage?->url(),
            ] : null,
            'sections' => $page->sections->map(fn ($section) => [
                'id' => $section->id,
                'type' => $section->type,
                'sort_order' => $section->sort_order,
                'is_visible' => $section->is_visible,
                'content' => $section->content,
            ]),
        ];
    }
}
