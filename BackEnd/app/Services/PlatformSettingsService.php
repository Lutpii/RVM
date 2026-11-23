<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

class PlatformSettingsService
{
    private const FILE = 'platform_settings.json';

    private const DEFAULTS = [
        'composter_points_per_kg' => 10,
        'composter_kg_co2_per_kg' => 0.44,
    ];

    public function __construct(private SettingsStore $store)
    {
    }

    public function path(): string
    {
        return Storage::disk('local')->path(self::FILE);
    }

    /** @return array{composter_points_per_kg: int, composter_kg_co2_per_kg: float} */
    public function load(): array
    {
        $stored = $this->store->get('platform_settings');
        if ($stored === null) {
            $disk = Storage::disk('local');
            $legacy = $disk->exists(self::FILE) ? json_decode($disk->get(self::FILE) ?? '', true) : null;
            $stored = $this->store->initialize('platform_settings', $this->normalize(is_array($legacy) ? $legacy : null));
        }

        return $this->normalize($stored);
    }

    private function normalize(?array $stored): array
    {
        $points = $stored['composter_points_per_kg'] ?? null;
        $carbon = $stored['composter_kg_co2_per_kg'] ?? null;

        return [
            'composter_points_per_kg' => is_int($points) && $points >= 1 && $points <= 1000
                ? $points
                : self::DEFAULTS['composter_points_per_kg'],
            'composter_kg_co2_per_kg' => is_numeric($carbon) && $carbon >= 0.01 && $carbon <= 5
                ? (float) $carbon
                : self::DEFAULTS['composter_kg_co2_per_kg'],
        ];
    }

    public function save(array $settings): void
    {
        $this->store->put('platform_settings', [
            'composter_points_per_kg' => (int) $settings['composter_points_per_kg'],
            'composter_kg_co2_per_kg' => (float) $settings['composter_kg_co2_per_kg'],
        ]);
    }
}
