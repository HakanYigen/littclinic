<?php

namespace App\Modules\System\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class SystemController extends Controller
{
    use AuthorizesRequests;

    /**
     * Kuyruk sağlığı: bekleyen iş, başarısız iş, en eski bekleyen işin yaşı.
     */
    public function queueStatus(Request $request): JsonResponse
    {
        $this->authorize('settings.manage');

        $pending = DB::table('jobs')->count();
        $failed = DB::table('failed_jobs')->count();
        $oldest = DB::table('jobs')->min('created_at');

        $oldestMinutes = $oldest
            ? max(0, (int) round((now()->timestamp - (int) $oldest) / 60))
            : null;

        return response()->json([
            'data' => [
                'pending_jobs' => $pending,
                'failed_jobs' => $failed,
                'oldest_pending_minutes' => $oldestMinutes,
                'queue_connection' => config('queue.default'),
                'scheduler_note' => 'Paylaşımlı hostingte cron: * * * * * php artisan schedule:run',
                'app' => [
                    'laravel' => app()->version(),
                    'php' => PHP_VERSION,
                    'environment' => app()->environment(),
                ],
            ],
        ]);
    }
}
