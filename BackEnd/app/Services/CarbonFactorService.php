<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

class CarbonFactorService
{
    private const CACHE_KEY = 'carbon_factors.loaded';

    public function __construct(private SettingsStore $store)
    {
    }

    /** @return array<string, float> */
    public function load(): array
    {
        // Request attributes cannot leak into the next request in a long-lived worker.
        $request = request();
        if ($request->attributes->has(self::CACHE_KEY)) {
            return $request->attributes->get(self::CACHE_KEY);
        }

        $stored = $this->store->get('carbon_factors');
        if ($stored === null) {
            // Read the legacy value directly, avoiding a PlatformSettingsService cycle.
            $legacy = $this->store->get('platform_settings');
            if ($legacy === null) {
                $disk = Storage::disk('local');
                $legacy = $disk->exists('platform_settings.json')
                    ? json_decode($disk->get('platform_settings.json'), true) : null;
            }
            $seed = [];
            if (is_array($legacy) && array_key_exists('composter_kg_co2_per_kg', $legacy)) {
                $seed['food_waste'] = $legacy['composter_kg_co2_per_kg'];
            }
            $stored = $this->store->initialize('carbon_factors', $this->normalize($seed));
        }

        $factors = $this->normalize($stored);
        $request->attributes->set(self::CACHE_KEY, $factors);
        return $factors;
    }

    public function save(array $factors): void
    {
        $this->store->put('carbon_factors', $this->normalize($factors));
        $this->forget();
    }

    public function forget(): void
    {
        request()->attributes->remove(self::CACHE_KEY);
    }

    private function normalize(array $stored): array
    {
        $factors = [];
        foreach (CarbonService::SOURCES as $material => $source) {
            $default = $source[$material === 'food_waste' ? 'kg_co2e_per_kg' : 'kg_co2e_per_item'];
            $value = $stored[$material] ?? null;
            $min = $material === 'food_waste' ? 0.01 : 0;
            $factors[$material] = is_numeric($value) && $value >= $min && $value <= 5
                ? (float) $value : $default;
        }
        return $factors;
    }
}
