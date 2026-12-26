<?php

namespace App\Modules\Printing\Http\Middleware;

use App\Modules\Printing\Models\PrinterDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printer agent kimlik doğrulaması: Bearer token → SHA-256 özeti ile
 * eşleşen aktif cihaz. Kısa ömürlü/cihaz bazlı token yönetimi Faz 10'da
 * genişletilecek; token yalnızca oluşturulurken bir kez gösterilir.
 */
class AuthenticatePrinterAgent
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            abort(401, 'Printer agent token gerekli.');
        }

        $device = PrinterDevice::query()
            ->where('agent_token_hash', hash('sha256', $token))
            ->where('is_active', true)
            ->first();

        if (! $device) {
            abort(401, 'Geçersiz veya pasif printer agent token.');
        }

        $request->attributes->set('printer_device', $device);

        return $next($request);
    }
}
