<?php

namespace App\Support;

use App\Services\SettingsStore;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class BinSimulation
{
    public const DEFAULTS = ['aluminum' => 0.25, 'plastic' => 0.5, 'paper' => 0.75];

    public function __construct(private SettingsStore $store) {}

    public function load(): array
    {
        // No process/cache estimates: every writer sees the persisted configuration.
        return DB::transaction(fn () => $this->store->initialize('bin_simulation', self::DEFAULTS), 3);
    }

    public function incrementFor(string $material): float
    {
        if (!array_key_exists($material, self::DEFAULTS)) throw new InvalidArgumentException('Unsupported simulated material');
        return (float) $this->load()[$material];
    }
}
