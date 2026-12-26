<?php

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Kritik işlemlerin denetim kaydı. KVKK uyarınca hassas alanlar loglanmaz.
 */
class AuditService
{
    /**
     * Audit log'a asla yazılmayacak alan adları (KVKK / güvenlik).
     */
    public const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'remember_token',
        'token',
        'api_token',
        'national_id',
        'tc_no',
        'tc_kimlik',
        'credit_card',
        'card_number',
        'iban',
    ];

    public function record(
        string $action,
        ?Model $subject = null,
        array $metadata = [],
        ?array $before = null,
        ?array $after = null,
        ?Model $actor = null,
    ): AuditLog {
        $actor ??= Auth::user();

        $payload = array_filter([
            'metadata' => $metadata,
            'before' => $before,
            'after' => $after,
        ], fn ($value) => $value !== null);

        $request = request();

        return AuditLog::query()->create([
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => self::redact($payload),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }

    public static function redact(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }

        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), self::REDACTED_KEYS, true)) {
                $data[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $data[$key] = self::redact($value);
            }
        }

        return $data;
    }
}
