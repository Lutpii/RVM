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
        // Demo RVM activity for every day of the last 30 (fills days missed while the free
        // server slept, tops today up gradually; idle runs are quick). No simulated admin audit entries.
        $schedule->command('rvm:demo-data --days=30 --continuous --no-admin-logs')->everyFifteenMinutes()->withoutOverlapping(30)
            ->when(fn () => \App\Support\DemoRoleFlag::enabled() && \App\Support\DemoRoleFlag::ticksEnabled() && !\App\Support\OpsPause::active());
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
