<?php

namespace App\Providers;

use App\Modules\Notifications\Contracts\SmsProviderInterface;
use App\Modules\Notifications\Contracts\WhatsAppProviderInterface;
use App\Modules\Notifications\Providers\NetgsmClient;
use App\Modules\Notifications\Providers\NetgsmSmsProvider;
use App\Modules\Notifications\Providers\WhatsAppBusinessProvider;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Policies\PatientPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Super Admin her işleme yetkilidir; diğerleri rol-izin eşlemesiyle çalışır.
        Gate::before(fn ($user, $ability) => $user->hasRole('super_admin') ? true : null);

        // Kaynak bazlı yetkiler (Policy'ler)
        Gate::policy(Patient::class, PatientPolicy::class);

        // Bildirim sağlayıcıları: arayüz → adaptör. Sağlayıcı değişince
        // randevu/hatırlatma kodu değişmez.
        $this->app->bind(SmsProviderInterface::class, fn () => new NetgsmSmsProvider(
            new NetgsmClient(config('notifications.netgsm')),
            config('notifications.netgsm.sender'),
        ));

        $this->app->bind(WhatsAppProviderInterface::class, fn () => new WhatsAppBusinessProvider(
            config('notifications.whatsapp'),
        ));

        // İzin kataloğundaki her yetki bir gate olarak tanımlanır:
        // $this->authorize('appointments.view') / $user->can('...') çalışır.
        foreach (config('permissions.catalog', []) as $group) {
            foreach (array_keys($group) as $permission) {
                Gate::define($permission, fn ($user) => $user->hasPermission($permission));
            }
        }

        RateLimiter::for('login', function ($job) {
            $email = strtolower((string) $job->input('email'));

            return [
                Limit::perMinute(5)->by($job->ip().'|'.$email),
                Limit::perMinute(20)->by($job->ip()),
            ];
        });

        // Genel API limiti (kimlik doğrulanmış kullanıcı veya IP başına)
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });
    }
}
