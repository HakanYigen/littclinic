<?php

namespace App\Modules\Notifications\Console;

use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Console\Command;

class DispatchRemindersCommand extends Command
{
    protected $signature = 'notifications:dispatch-reminders';

    protected $description = 'Zamanı gelmiş randevu hatırlatmalarını izin kontrolünden geçirip kuyruğa alır.';

    public function handle(NotificationService $service): int
    {
        $count = $service->dispatchDueReminders();

        $this->info("{$count} bildirim kuyruğa alındı.");

        return self::SUCCESS;
    }
}
