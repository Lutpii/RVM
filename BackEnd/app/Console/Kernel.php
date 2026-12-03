<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('rvm:bin-alerts')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('sessions:expire-stale')->everyFiveMinutes();
        $schedule->command('platform:tick')->everyTenMinutes()->when(fn () => config('platform.enabled') && \App\Support\DemoRoleFlag::ticksEnabled());
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
