<?php

namespace App\Modules\Cms\Http\Controllers;

use App\Modules\Cms\Models\Page;
use App\Modules\Cms\Services\ContactMessageService;
use App\Modules\Cms\Services\PublicSiteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/**
 * Herkese açık kurumsal site (sunucu tarafı Blade render).
 * Yol: /site (config('cms.public_prefix') ile değiştirilebilir).
 */
class PublicSiteController extends Controller
{
    public function __construct(private readonly PublicSiteService $site) {}

    public function home(): View
    {
        $page = $this->site->homePage();

        abort_if($page === null, 404, 'Henüz yayınlanmış bir sayfa yok.');

        return $this->render($page);
    }

    public function show(string $slug): View
    {
        $page = $this->site->findPage($slug);

        abort_if($page === null, 404);

        return $this->render($page);
    }

    public function preview(Request $request, Page $page): View
    {
        abort_unless($request->hasValidSignature(), 403);

        $page->load(['sections' => fn ($query) => $query->where('is_visible', true), 'seo']);

        return $this->render($page);
    }

    public function service(string $slug): View
    {
        $service = $this->site->serviceBySlug($slug);

        abort_if($service === null, 404);

        return view('site.service', array_merge($this->shared(), [
            'page' => null,
            'service' => $service,
            'related' => $this->site->relatedServices($service),
        ]));
    }

    public function category(string $slug): View
    {
        $category = $this->site->categoryBySlug($slug);

        abort_if($category === null, 404);

        return view('site.category', array_merge($this->shared(), [
            'page' => null,
            'category' => $category,
        ]));
    }

    public function sitemap(): Response
    {
        $prefix = trim((string) config('cms.public_prefix'), '/');
        $base = url($prefix !== '' ? '/'.$prefix : '/');

        $pages = $this->site->publicPages()
            ->orderBy('id')
            ->get(['slug', 'updated_at'])
            ->map(fn ($page) => [
                'url' => $base.'/'.$page->slug,
                'updated_at' => $page->updated_at?->toAtomString(),
            ]);

        $services = $this->site->services()
            ->map(fn ($service) => [
                'url' => $base.'/hizmet/'.$service->slug,
                'updated_at' => $service->updated_at?->toAtomString(),
            ]);

        $categories = $this->site->categories()
            ->map(fn ($category) => [
                'url' => $base.'/kategori/'.$category->slug,
                'updated_at' => $category->updated_at?->toAtomString(),
            ]);

        return response()
            ->view('site.sitemap', ['urls' => $pages->merge($services)->merge($categories)])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function contact(Request $request, ContactMessageService $messages): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'message' => ['required', 'string', 'max:5000'],
            'website' => ['nullable', 'string', 'max:255'], // honeypot
        ]);

        $saved = $messages->submit($data, $request);

        return back()->with('contact_status', $saved
            ? 'Mesajınız alındı. En kısa sürede dönüş yapılacak.'
            : 'Mesajınız alındı.');
    }

    private function render(Page $page): View
    {
        return view('site.page', array_merge($this->shared(), ['page' => $page]));
    }

    /**
     * Tüm kurumsal sayfaların paylaştığı veri kümesi.
     *
     * @return array<string, mixed>
     */
    private function shared(): array
    {
        return [
            'menu' => $this->site->menu('main'),
            'settings' => $this->site->settings(),
            'faqs' => $this->site->faqs(),
            'testimonials' => $this->site->testimonials(),
            'banners' => $this->site->banners(),
            'services' => $this->site->services(),
            'featuredServices' => $this->site->featuredServices(),
            'categories' => $this->site->categories(),
        ];
    }
}
