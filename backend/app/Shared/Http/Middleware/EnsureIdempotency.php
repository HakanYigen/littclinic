<?php

namespace App\Shared\Http\Middleware;

use App\Shared\Models\IdempotencyKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `Idempotency-Key` header'ı ile kritik POST işlemlerini korur:
 * aynı kullanıcı + anahtar tekrar gelirse ilk başarılı yanıt AYNEN döner;
 * mükerrer kayıt oluşmaz.
 */
class EnsureIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if (! $key || ! $request->isMethod('post')) {
            return $next($request);
        }

        $userId = $request->user()?->id;

        $existing = IdempotencyKey::query()
            ->where('user_id', $userId)
            ->where('key', $key)
            ->first();

        if ($existing) {
            if ($existing->endpoint !== $request->path()) {
                return response()->json([
                    'message' => 'Bu Idempotency-Key başka bir istekte kullanılmış.',
                ], 422);
            }

            return response()->json($existing->response_body, $existing->response_code);
        }

        $response = $next($request);

        $status = $response->getStatusCode();

        if ($status >= 200 && $status < 300) {
            $body = json_decode((string) $response->getContent(), true);

            IdempotencyKey::query()->create([
                'user_id' => $userId,
                'key' => $key,
                'endpoint' => $request->path(),
                'response_code' => $status,
                'response_body' => is_array($body) ? $body : null,
            ]);
        }

        return $response;
    }
}
