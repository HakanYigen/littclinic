<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Zamanlanmış işler
|--------------------------------------------------------------------------
| Paylaşımlı hostingte cron: * * * * * php artisan schedule:run
*/

// Randevu hatırlatmalarını kuyruğa al (24s önce; ayarla değiştirilebilir)
Schedule::command('notifications:dispatch-reminders')->everyMinute()->withoutOverlapping();

// SMS teslimat raporlarını çek (202 kabulü teslimat sayılmaz)
Schedule::command('notifications:pull-delivery-reports')->everyFiveMinutes()->withoutOverlapping();
