<?php

namespace App\Core\Hooks;

use Illuminate\Console\Scheduling\Schedule;

/**
 * Zamanlanmış görevler (Core\Jobs\Scheduler; cron yoksa panel istekleri tetikler). Görevin adı (`name()`) tektir.
 */
interface Schedules
{
    public function schedule(Schedule $schedule): void;
}
