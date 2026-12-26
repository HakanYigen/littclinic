<?php

use App\Modules\Cms\Http\Middleware\CheckRedirects;
use App\Modules\Printing\Http\Middleware\AuthenticatePrinterAgent;
use App\Shared\Http\Middleware\EnsureIdempotency;
use App\Shared\Http\Middleware\EnsurePermission;
use App\Shared\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Modules/Notifications/Console',
        __DIR__.'/../app/Modules/System/Console',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);

        $middleware->alias([
            'permission' => EnsurePermission::class,
            'idempotent' => EnsureIdempotency::class,
            'printer.agent' => AuthenticatePrinterAgent::class,
            'site.redirect' => CheckRedirects::class,
        ]);

        // Laravel 13 varsayılan misafir yönlendirmesi route('login') arar;
        // API'de 'login' route'u olmadığı için 500 üretir. API isteklerinde
        // yönlendirme yok → JSON 401 döner (exception handler'da biçimlenir).
        $middleware->redirectGuestsTo(function (Request $request) {
            return ($request->is('api/*') || $request->expectsJson()) ? null : '/';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Kimlik doğrulama hatalarında her zaman JSON 401 (curl/tarayıcı
        // dahil); 'login' route'u tanımlı olmadığı için HTML yönlendirmesi
        // kullanılmaz.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'Bu işlem için giriş yapmalısınız.'], 401);
            }

            return null;
        });
    })->create();
