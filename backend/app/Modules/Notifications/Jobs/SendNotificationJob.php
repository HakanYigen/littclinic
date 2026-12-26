<?php

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Models\NotificationJob;
use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Bildirim gönderimi kuyruk üzerinden yapılır. Geçici sağlayıcı hatalarında
 * backoff ile yeniden denenir; kalıcı hatalarda iş başarısız işaretlenir.
 */
class SendNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $notificationJobId) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(NotificationService $service): void
    {
        $job = NotificationJob::query()->findOrFail($this->notificationJobId);

        $service->process($job);
    }
}
