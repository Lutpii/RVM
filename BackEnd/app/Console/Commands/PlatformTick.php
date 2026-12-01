<?php

namespace App\Console\Commands;

use App\Services\PlatformSimulation;
use Illuminate\Console\Command;

class PlatformTick extends Command
{
    protected $signature = 'platform:tick';
    protected $description = 'Add scheduled simulated Compactor and Composter activity';

    public function handle(PlatformSimulation $simulation): int
    {
        if (!config('platform.enabled') || !\App\Support\DemoRoleFlag::ticksEnabled()) {
            return self::SUCCESS;
        }

        if (\App\Support\OpsPause::active()) {
            $this->info('Skipped: operations paused.');
            return self::SUCCESS;
        }
        try {
            $counts = $simulation->tick(now());
        } catch (\App\Exceptions\PausedForMaintenance $e) {
            // A pause won after the fast check. No later tick writers are admitted.
            $this->info('Skipped: operations paused.');
            return self::SUCCESS;
        }
        if ($counts['booth_skipped'] ?? false) $this->warn(__('messages.platform_booth_skipped'));
        $this->info("Added {$counts['compactor_batches']} simulated batches and {$counts['composter_deposits']} simulated deposits.");

        return self::SUCCESS;
    }
}
