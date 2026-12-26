<?php

use App\Modules\Cms\Http\Controllers\PublicSiteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
| Panel arayüzü `frontend/` altındaki Vue SPA'dır (geliştirmede Vite dev
| server, üretimde derlenmiş statik dosyalar).
|
| Kurumsal site: sunucu tarafında Blade ile render edilir (/site, prefix
| CMS_PUBLIC_PREFIX ile değiştirilebilir). Eski URL'ler için 301 yönlendirme
| middleware'i bu gruba bağlıdır.
*/

Route::prefix(config('cms.public_prefix'))->name('site.')->middleware('site.redirect')->group(function () {
    Route::get('/', [PublicSiteController::class, 'home'])->name('home');
    Route::get('/preview/{page}', [PublicSiteController::class, 'preview'])->name('preview');
    // Hizmet ve kategori detayları geniş yakalayıcıdan ÖNCE tanımlanmalı.
    Route::get('/hizmet/{slug}', [PublicSiteController::class, 'service'])->name('service');
    Route::get('/kategori/{slug}', [PublicSiteController::class, 'category'])->name('category');
    Route::get('/sitemap.xml', [PublicSiteController::class, 'sitemap'])->name('sitemap');
    Route::post('/contact', [PublicSiteController::class, 'contact'])->middleware('throttle:20,1')->name('contact');
    // Geniş yakalayıcı: eski URL'ler Türkçe karakter içerir; 301 middleware'i
    // route eşleştikten sonra çalıştığı için her yolu yakalaması gerekir.
    Route::get('/{slug}', [PublicSiteController::class, 'show'])->where('slug', '.*')->name('page');
});

Route::get('/', function () {
    $spa = public_path('index.html');

    if (is_file($spa)) {
        return response()->file($spa);
    }

    return response()->json([
        'app' => 'LittClinic API',
        'version' => 'v1',
        'api' => url('/api/v1'),
        'docs' => 'README.md',
    ]);
});

// SPA fallback: /hastalar, /randevular, ... → index.html (üretimde)
Route::get('/{any}', function () {
    $spa = public_path('index.html');

    if (is_file($spa)) {
        return response()->file($spa);
    }

    abort(404);
})->where('any', '^(?!api|up|storage).*$');
