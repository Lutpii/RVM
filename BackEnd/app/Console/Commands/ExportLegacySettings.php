<?php

namespace App\Console\Commands;

use App\Services\LegacySettingsSnapshot;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Throwable;

class ExportLegacySettings extends Command
{
    protected $signature = 'settings:export-legacy {path : Destination JSON snapshot path}';
    protected $description = 'Export legacy JSON settings without accessing the database';

    public function handle(LegacySettingsSnapshot $snapshots, Filesystem $files): int
    {
        try {
            $snapshot = $snapshots->readLegacy();
            $files->replace($this->argument('path'), json_encode($snapshot, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL, 0600);
        } catch (Throwable $e) {
            // Do not include exception payloads: malformed legacy data may contain secrets.
            $this->error('Unable to export legacy settings. Check the source files and destination path.');
            return self::FAILURE;
        }

        $this->info('Legacy settings snapshot exported.');
        return self::SUCCESS;
    }
}
