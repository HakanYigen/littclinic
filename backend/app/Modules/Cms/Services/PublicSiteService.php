<?php

namespace App\Modules\Cms\Services;

use App\Modules\Cms\Models\Banner;
use App\Modules\Cms\Models\Faq;
use App\Modules\Cms\Models\Menu;
use App\Modules\Cms\Models\MenuItem;
use App\Modules\Cms\Models\Page;
use App\Modules\Cms\Models\SiteSetting;
use App\Modules\Cms\Models\Testimonial;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Kurumsal sitenin herkese açık veri kaynağı. Yalnızca yayınlanmış
 * (veya zamanı gelmiş) sayfalar ve aktif içerikler döner.
 */
class PublicSiteService
{
    /**
     * Eski sistemden aktarılan hizmetlerin kategorisi. Bu hizmetler panelde
     * kullanılır (randevu/fiyat) ancak kurumsal sitede listelenmez.
     */
    private const IMPORTED_SERVICE_CATEGORY = 'eski-sistem-hizmetleri';

    /**
     * @return Builder<Page>
     */
    public function publicPages()
    {
        return Page::query()
            ->whereIn('status', [Page::STATUS_PUBLISHED, Page::STATUS_SCHEDULED])
            ->where(fn ($query) => $query
                ->whereNull('published_at')
                ->orWhere('published_at', '<=', now()));
    }

    public function findPage(string $slug): ?Page
    {
        return $this->publicPages()
            ->with(['sections' => fn ($query) => $query->where('is_visible', true), 'seo'])
            ->where('slug', trim($slug, '/'))
            ->first();
    }

    public function homePage(): ?Page
    {
        return $this->findPage('home')
            ?? $this->publicPages()->with(['sections' => fn ($q) => $q->where('is_visible', true), 'seo'])->orderBy('id')->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function menu(string $code = 'main'): array
    {
        $menu = Menu::query()
            ->where('code', $code)
            ->with(['items' => fn ($query) => $query
                ->where('is_active', true)
                ->whereNull('parent_id')
                ->with(['children' => fn ($children) => $children->where('is_active', true), 'page'])])
            ->first();

        if (! $menu) {
            return [];
        }

        $map = function (MenuItem $item) use (&$map): array {
            return [
                'label' => $item->label,
                'url' => $item->resolvedUrl(),
                'children' => $item->children->map($map)->all(),
            ];
        };

        return $menu->items->map($map)->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $defaults = config('cms.default_settings', []);

        $stored = SiteSetting::query()
            ->get()
            ->mapWithKeys(fn (SiteSetting $setting) => [$setting->key => $setting->value])
            ->all();

        $settings = array_merge($defaults, $stored);

        foreach (['site.logo_header', 'site.logo_footer', 'site.favicon', 'site.og_image'] as $key) {
            if (isset($settings[$key])) {
                $settings[$key] = SiteSetting::localizeMediaUrl($settings[$key]);
            }
        }

        return $settings;
    }

    /**
     * @return Collection<int, Faq>
     */
    public function faqs(): Collection
    {
        return Faq::query()->where('is_active', true)->orderBy('sort_order')->get();
    }

    /**
     * @return Collection<int, Testimonial>
     */
    public function testimonials(): Collection
    {
        return Testimonial::query()->where('is_active', true)->orderBy('sort_order')->get();
    }

    /**
     * @return Collection<int, Banner>
     */
    public function banners(): Collection
    {
        return Banner::query()->where('is_active', true)->with('image')->orderBy('sort_order')->get();
    }

    /**
     * @return Collection<int, Service>
     */
    public function services(): Collection
    {
        return $this->excludeImportedServices(Service::query()->where('is_active', true))
            ->with('category:id,name,slug')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Service>
     */
    public function featuredServices(int $limit = 4): Collection
    {
        return $this->excludeImportedServices(Service::query())
            ->where('is_active', true)
            ->where('is_featured', true)
            ->with('category:id,name,slug')
            ->orderBy('sort_order')
            ->limit($limit)
            ->get();
    }

    /**
     * @return Collection<int, ServiceCategory>
     */
    public function categories(): Collection
    {
        return ServiceCategory::query()
            ->where('is_active', true)
            ->where('slug', '!=', self::IMPORTED_SERVICE_CATEGORY)
            ->with(['services' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function serviceBySlug(string $slug): ?Service
    {
        return $this->excludeImportedServices(Service::query()->where('is_active', true))
            ->where('slug', $slug)
            ->with('category')
            ->first();
    }

    public function categoryBySlug(string $slug): ?ServiceCategory
    {
        return ServiceCategory::query()
            ->where('is_active', true)
            ->where('slug', '!=', self::IMPORTED_SERVICE_CATEGORY)
            ->where('slug', $slug)
            ->with(['services' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('name')])
            ->first();
    }

    /**
     * @return Collection<int, Service>
     */
    public function relatedServices(Service $service, int $limit = 3): Collection
    {
        return $this->excludeImportedServices(Service::query()->where('is_active', true))
            ->whereKeyNot($service->getKey())
            ->when($service->category_id, fn ($query) => $query->where('category_id', $service->category_id))
            ->orderBy('sort_order')
            ->limit($limit)
            ->get();
    }

    /**
     * Eski sistemden aktarılan hizmetleri herkese açık sorgulardan çıkarır.
     *
     * @param  Builder<Service>  $query
     * @return Builder<Service>
     */
    private function excludeImportedServices(Builder $query): Builder
    {
        return $query->where(function (Builder $inner): void {
            $inner->whereNull('category_id')
                ->orWhereDoesntHave(
                    'category',
                    fn (Builder $category) => $category->where('slug', self::IMPORTED_SERVICE_CATEGORY),
                );
        });
    }
}
