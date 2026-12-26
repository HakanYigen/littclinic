<?php

namespace App\Modules\Cms\Http\Controllers;

use App\Modules\Cms\Http\Requests\MediaStoreRequest;
use App\Modules\Cms\Http\Requests\MenuItemStoreRequest;
use App\Modules\Cms\Http\Requests\RedirectStoreRequest;
use App\Modules\Cms\Models\Banner;
use App\Modules\Cms\Models\ContactMessage;
use App\Modules\Cms\Models\Faq;
use App\Modules\Cms\Models\MediaAsset;
use App\Modules\Cms\Models\Menu;
use App\Modules\Cms\Models\MenuItem;
use App\Modules\Cms\Models\Redirect;
use App\Modules\Cms\Models\SeoMetadata;
use App\Modules\Cms\Models\SiteSetting;
use App\Modules\Cms\Models\Testimonial;
use App\Modules\Services\Models\Service;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * CMS yan yönetimleri: menü, medya, içerik blokları, site ayarları,
 * yönlendirmeler ve iletişim mesajları.
 */
class CmsSiteController extends Controller
{
    use AuthorizesRequests;

    /*
    |---------------------------------------------------------------
    | Menüler
    |---------------------------------------------------------------
    */

    public function menus(): JsonResponse
    {
        $this->authorize('cms.menus.manage');

        $menus = Menu::query()->with(['items.children', 'items.page:id,slug,title'])->orderBy('id')->get();

        return response()->json([
            'data' => $menus->map(fn (Menu $menu) => [
                'id' => $menu->id,
                'code' => $menu->code,
                'name' => $menu->name,
                'items' => $menu->items->whereNull('parent_id')->map(fn (MenuItem $item) => $this->menuItemPayload($item)),
            ]),
        ]);
    }

    public function storeMenu(Request $request): JsonResponse
    {
        $this->authorize('cms.menus.manage');

        $menu = Menu::query()->create($request->validate([
            'code' => ['required', 'string', 'max:60', 'alpha_dash', Rule::unique('menus', 'code')],
            'name' => ['required', 'string', 'max:120'],
        ]));

        return response()->json(['data' => $menu], 201);
    }

    public function storeMenuItem(MenuItemStoreRequest $request, Menu $menu): JsonResponse
    {
        $this->authorize('cms.menus.manage');

        $item = $menu->items()->create($request->validated() + ['sort_order' => $request->integer('sort_order', 0)]);

        return response()->json(['data' => $this->menuItemPayload($item->load('page'))], 201);
    }

    public function updateMenuItem(MenuItemStoreRequest $request, MenuItem $item): JsonResponse
    {
        $this->authorize('cms.menus.manage');

        $item->update($request->validated());

        return response()->json(['data' => $this->menuItemPayload($item->fresh('page'))]);
    }

    public function destroyMenuItem(MenuItem $item): JsonResponse
    {
        $this->authorize('cms.menus.manage');

        $item->delete();

        return response()->json(['message' => 'Menü öğesi silindi.']);
    }

    /*
    |---------------------------------------------------------------
    | Medya
    |---------------------------------------------------------------
    */

    public function media(): JsonResponse
    {
        $this->authorize('cms.media.manage');

        return response()->json([
            'data' => MediaAsset::query()->orderByDesc('id')->limit(200)->get()->map(fn (MediaAsset $media) => [
                'id' => $media->id,
                'name' => $media->name,
                'alt_text' => $media->alt_text,
                'mime' => $media->mime,
                'size' => $media->size,
                'url' => $media->url(),
                'created_at' => $media->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function storeMedia(MediaStoreRequest $request): JsonResponse
    {
        $this->authorize('cms.media.manage');

        $file = $request->file('file');
        $path = $file->store('media/'.now()->format('Y/m'), 'public');

        $media = MediaAsset::query()->create([
            'name' => $request->string('name', $file->getClientOriginalName())->toString(),
            'disk' => 'public',
            'path' => $path,
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'alt_text' => $request->input('alt_text'),
            'uploaded_by' => $request->user()->id,
        ]);

        return response()->json(['data' => ['id' => $media->id, 'url' => $media->url()]], 201);
    }

    public function updateMedia(Request $request, MediaAsset $media): JsonResponse
    {
        $this->authorize('cms.media.manage');

        $media->update($request->validate([
            'name' => ['sometimes', 'string', 'max:200'],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ]));

        return response()->json(['data' => ['id' => $media->id, 'alt_text' => $media->alt_text]]);
    }

    public function destroyMedia(MediaAsset $media): JsonResponse
    {
        $this->authorize('cms.media.manage');

        $url = $media->url();
        $inUse = Banner::query()->where('image_media_id', $media->id)->exists()
            || SeoMetadata::query()->where('og_image_media_id', $media->id)->exists()
            || Service::query()->where('featured_image', $url)->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'media' => ['Bu medya bir içerikte kullanılıyor. Önce ilgili içerikten kaldırın.'],
            ]);
        }

        Storage::disk($media->disk)->delete($media->path);
        $media->delete();

        return response()->json(['message' => 'Medya silindi.']);
    }

    /*
    |---------------------------------------------------------------
    | İçerik blokları (faq/testimonial/banner)
    |---------------------------------------------------------------
    */

    public function blocks(string $type): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        return response()->json(['data' => [
            'type' => $type,
            'items' => $this->blockModel($type)::query()->orderBy('sort_order')->orderByDesc('id')->get(),
        ]]);
    }

    public function storeBlock(Request $request, string $type): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $model = $this->blockModel($type);

        $block = $model::query()->create($this->validateBlock($request, $type));

        return response()->json(['data' => $block], 201);
    }

    public function updateBlock(Request $request, string $type, int $id): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $model = $this->blockModel($type);
        $block = $model::query()->findOrFail($id);
        $block->update($this->validateBlock($request, $type, true));

        return response()->json(['data' => $block->fresh()]);
    }

    public function destroyBlock(string $type, int $id): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $model = $this->blockModel($type);
        $model::query()->findOrFail($id)->delete();

        return response()->json(['message' => 'İçerik silindi.']);
    }

    /*
    |---------------------------------------------------------------
    | Site ayarları
    |---------------------------------------------------------------
    */

    public function settings(): JsonResponse
    {
        $this->authorize('settings.manage');

        $stored = SiteSetting::query()->get()->mapWithKeys(function (SiteSetting $setting) {
            $value = $setting->value;

            if (str_starts_with($setting->key, 'site.logo_') || in_array($setting->key, ['site.favicon', 'site.og_image'], true)) {
                $value = SiteSetting::localizeMediaUrl($value);
            }

            return [$setting->key => $value];
        });

        return response()->json([
            'data' => $stored,
            'defaults' => config('cms.default_settings'),
        ]);
    }

    /**
     * Panel ve giriş ekranının kullanacağı marka bilgisi. Herkese açıktır;
     * yalnızca sitede zaten görünen logo/favicon ve işletme adını döner.
     */
    public function branding(): JsonResponse
    {
        $defaults = config('cms.default_settings');

        return response()->json([
            'data' => [
                'clinic_name' => SiteSetting::get('site.clinic_name', $defaults['site.clinic_name'] ?? 'LittClinic'),
                'logo_header' => SiteSetting::localizeMediaUrl(SiteSetting::get('site.logo_header', $defaults['site.logo_header'] ?? '')),
                'logo_footer' => SiteSetting::localizeMediaUrl(SiteSetting::get('site.logo_footer', $defaults['site.logo_footer'] ?? '')),
                'favicon' => SiteSetting::localizeMediaUrl(SiteSetting::get('site.favicon', $defaults['site.favicon'] ?? '')),
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $this->authorize('settings.manage');

        $data = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable'],
        ]);

        foreach ($data['settings'] as $key => $value) {
            if (! is_string($key) || mb_strlen($key) > 120) {
                continue;
            }

            SiteSetting::set($key, is_scalar($value) || $value === null ? $value : null);
        }

        return response()->json(['data' => SiteSetting::query()->get()->mapWithKeys(fn (SiteSetting $s) => [$s->key => $s->value])]);
    }

    /*
    |---------------------------------------------------------------
    | Yönlendirmeler (301)
    |---------------------------------------------------------------
    */

    public function redirects(): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        return response()->json(['data' => Redirect::query()->orderByDesc('id')->get()]);
    }

    public function storeRedirect(RedirectStoreRequest $request): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $data = $this->normalizeRedirect($request->validated());

        $redirect = Redirect::query()->create($data);

        return response()->json(['data' => $redirect], 201);
    }

    public function updateRedirect(RedirectStoreRequest $request, Redirect $redirect): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $data = $this->normalizeRedirect($request->validated());

        if ($data['from_path'] !== $redirect->from_path) {
            validator(['from_path' => $data['from_path']], ['from_path' => Rule::unique('redirects', 'from_path')])->validate();
        }

        $redirect->update($data);

        return response()->json(['data' => $redirect->fresh()]);
    }

    public function destroyRedirect(Redirect $redirect): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $redirect->delete();

        return response()->json(['message' => 'Yönlendirme silindi.']);
    }

    /*
    |---------------------------------------------------------------
    | İletişim mesajları
    |---------------------------------------------------------------
    */

    public function contactMessages(Request $request): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $query = ContactMessage::query()->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json(['data' => $query->limit(200)->get()]);
    }

    public function updateContactMessage(Request $request, ContactMessage $message): JsonResponse
    {
        $this->authorize('cms.pages.manage');

        $message->update($request->validate([
            'status' => ['required', Rule::in([ContactMessage::STATUS_NEW, ContactMessage::STATUS_READ, ContactMessage::STATUS_ARCHIVED])],
        ]));

        return response()->json(['data' => $message->fresh()]);
    }

    /*
    |---------------------------------------------------------------
    | Yardımcılar
    |---------------------------------------------------------------
    */

    /**
     * @return array<string, mixed>
     */
    private function menuItemPayload(MenuItem $item): array
    {
        return [
            'id' => $item->id,
            'label' => $item->label,
            'url' => $item->url,
            'page_id' => $item->page_id,
            'page_slug' => $item->page?->slug,
            'resolved_url' => $item->resolvedUrl(),
            'sort_order' => $item->sort_order,
            'is_active' => $item->is_active,
            'children' => $item->children->map(fn (MenuItem $child) => $this->menuItemPayload($child)),
        ];
    }

    /**
     * @return class-string
     */
    private function blockModel(string $type): string
    {
        return match ($type) {
            'faq' => Faq::class,
            'testimonial' => Testimonial::class,
            'banner' => Banner::class,
            default => abort(404, 'Bilinmeyen içerik tipi.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBlock(Request $request, string $type, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate(match ($type) {
            'faq' => [
                'question' => [$required, 'string', 'max:255'],
                'answer' => [$required, 'string', 'max:5000'],
                'is_active' => ['nullable', 'boolean'],
                'sort_order' => ['nullable', 'integer', 'min:0'],
            ],
            'testimonial' => [
                'name' => [$required, 'string', 'max:120'],
                'title' => ['nullable', 'string', 'max:120'],
                'quote' => [$required, 'string', 'max:2000'],
                'is_active' => ['nullable', 'boolean'],
                'sort_order' => ['nullable', 'integer', 'min:0'],
            ],
            'banner' => [
                'title' => [$required, 'string', 'max:200'],
                'image_media_id' => ['nullable', Rule::exists('media_library', 'id')],
                'link_url' => ['nullable', 'string', 'max:255'],
                'is_active' => ['nullable', 'boolean'],
                'sort_order' => ['nullable', 'integer', 'min:0'],
            ],
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeRedirect(array $data): array
    {
        return [
            'from_path' => trim((string) $data['from_path'], '/'),
            'to_path' => (string) $data['to_path'],
            'status_code' => (int) ($data['status_code'] ?? 301),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
