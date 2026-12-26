<?php

namespace App\Modules\Cms\Http\Middleware;

use App\Modules\Cms\Models\Redirect;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Eski URL'ler için 301 yönlendirme. Site prefix'i (ör. /site) soyulduktan
 * sonra kalan yol `redirects.from_path` ile karşılaştırılır.
 */
class CheckRedirects
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('get') && ! $request->isMethod('head')) {
            return $next($request);
        }

        $prefix = trim((string) config('cms.public_prefix'), '/');
        // Yollar yüzde-kodlu gelebilir (Türkçe karakterler); redirect tablosunda düz metin tutulur.
        $path = trim(rawurldecode($request->path()), '/');

        if ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix.'/'))) {
            $path = trim(substr($path, strlen($prefix)), '/');
        }

        $redirect = Redirect::query()
            ->where('is_active', true)
            ->where('from_path', $path)
            ->first();

        if ($redirect) {
            $redirect->increment('hits');

            return redirect($redirect->to_path, $redirect->status_code);
        }

        return $next($request);
    }
}
