<?php

namespace App\Console\Commands;

use App\Services\LegacySettingsSnapshot;
use App\Services\SettingsStore;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportLegacySettings extends Command
{
    protected $signature = 'settings:import-legacy {path : Source JSON snapshot path}';
    protected $description = 'Initialize missing database settings from a validated legacy snapshot';

    public function handle(LegacySettingsSnapshot $snapshots, SettingsStore $store, Filesystem $files): int
    {
        try {
            $snapshot = $snapshots->validate(json_decode($files->get($this->argument('path')), true, 512, JSON_THROW_ON_ERROR));
            DB::transaction(function () use ($snapshot, $store) {
                foreach ($snapshot['settings'] as $key => $value) {
                    $store->initialize($key, $value);
                }
            });
        } catch (Throwable $e) {
            $this->error('Unable to import legacy settings. Check the snapshot and database migration.');
            return self::FAILURE;
        }

        $this->info('Legacy settings imported; existing database settings preserved.');
        return self::SUCCESS;
    }
}
