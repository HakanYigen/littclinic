<?php

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Enums\WaitPolicy;
use App\Modules\Appointments\Models\TransportAssignment;
use App\Shared\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Sürücü meşguliyet aralıkları (DECISIONS D-010):
 * 1. Alış + gidiş: pickup_at → pickup_at + travel (en az hizmet başlangıcına kadar)
 * 2. Bekliyorsa: seans boyunca bekleme (hizmet başlangıcı → bitişi)
 * 3. Dönüş gerekiyorsa: hizmet bitişi → bitiş + dönüş süresi
 * "Bırak-ayrıl" modelde sürücü seans boyunca bloke EDİLMEZ.
 */
class TransportPlanner
{
    /**
     * @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public static function intervalsFor(
        CarbonInterface $pickupAt,
        int $travelMinutes,
        CarbonInterface $serviceStart,
        CarbonInterface $serviceEnd,
        WaitPolicy $waitPolicy,
        bool $returnRequired,
        ?int $returnMinutes,
        int $bufferMinutes = 0,
    ): array {
        $pickupAt = CarbonImmutable::instance($pickupAt);
        $serviceStart = CarbonImmutable::instance($serviceStart);
        $serviceEnd = CarbonImmutable::instance($serviceEnd);

        $travelSegmentStart = $pickupAt;
        $travelSegmentEnd = $pickupAt->addMinutes($travelMinutes)->max($serviceStart);

        $intervals = [
            [$travelSegmentStart, $travelSegmentEnd],
        ];

        if ($waitPolicy === WaitPolicy::Wait) {
            $intervals[] = [$travelSegmentEnd, $serviceEnd];
        }

        if ($returnRequired) {
            $intervals[] = [$serviceEnd, $serviceEnd->addMinutes($returnMinutes ?? 0)];
        }

        // Sürücü/araç için sefer sonrası hazırlık tamponu (transport.buffer_minutes).
        if ($bufferMinutes > 0) {
            $lastIndex = count($intervals) - 1;
            $intervals[$lastIndex][1] = $intervals[$lastIndex][1]->addMinutes($bufferMinutes);
        }

        return $intervals;
    }

    /**
     * @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public static function occupiedIntervals(TransportAssignment $assignment): array
    {
        return self::intervalsFor(
            $assignment->pickup_at,
            $assignment->travel_minutes,
            $assignment->appointment->start_at,
            $assignment->appointment->end_at,
            $assignment->wait_policy,
            $assignment->return_required,
            $assignment->return_minutes,
            (int) Setting::get('transport.buffer_minutes', 10),
        );
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $first
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $second
     */
    public static function overlaps(array $first, array $second): bool
    {
        return $first[0] < $second[1] && $first[1] > $second[0];
    }
}
