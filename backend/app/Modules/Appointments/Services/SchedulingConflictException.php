<?php

namespace App\Modules\Appointments\Services;

use Exception;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;

/**
 * Çakışma uyarı ekranı içeriği: tüm çakışmalar + alternatif saatler + ulaşım
 * uyarıları. HTTP 409 ile döner; override ile kaydetmek için istemci
 * `override` + `override_reason` alanlarını tekrar gönderir.
 */
class SchedulingConflictException extends Exception implements Responsable
{
    /**
     * @param  array<int, array<string, mixed>>  $conflicts
     * @param  array<int, array<string, mixed>>  $alternatives
     * @param  array<int, string>  $transportWarnings
     */
    public function __construct(
        public readonly array $conflicts = [],
        public readonly array $alternatives = [],
        public readonly array $transportWarnings = [],
    ) {
        parent::__construct('Randevu zamanı mevcut randevu veya ulaşım görevleriyle çakışıyor.');
    }

    public function toResponse($request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'conflicts' => $this->conflicts,
            'alternatives' => $this->alternatives,
            'transport_warnings' => $this->transportWarnings,
        ], 409);
    }
}
