<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Регулярный сбор вакансий
|--------------------------------------------------------------------------
|
| Требует работающего планировщика:
| * php artisan schedule:work      (в foreground, для разработки)
| * * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1  (cron)
|
*/

Schedule::command('vacancies:parse')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->onOneServer();
