<?php

namespace App\Modules\Notifications\Console;

use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Console\Command;

class PullDeliveryReportsCommand extends Command
{
    protected $signature = 'notifications:pull-delivery-reports';

    protected $description = 'Kabul edilmiş SMS\'lerin teslimat raporlarını sağlayıcıdan çeker (202 ≠ teslimat).';

    public function handle(NotificationService $service): int
    {
        $count = $service->pullDeliveryReports();

        $this->info("{$count} rapor güncellendi.");

        return self::SUCCESS;
    }
}
