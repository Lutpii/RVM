<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/** The explicit handoff contains settings only, never environment/config secrets. */
class LegacySettingsSnapshot
{
    private const RULES = [
        'reward_config' => [
            'plastic' => 'required|integer|min:0|max:9999',
            'aluminum' => 'required|integer|min:0|max:9999',
            'glass' => 'required|integer|min:0|max:9999',
            'paper' => 'required|integer|min:0|max:9999',
        ],
        'compactor_settings' => [
            'plastic' => 'required|integer|between:1,10',
            'aluminum' => 'required|integer|between:1,10',
            'points_plastic' => 'sometimes|integer|min:0|max:9999',
            'points_aluminum' => 'sometimes|integer|min:0|max:9999',
        ],
        'platform_settings' => [
            'composter_points_per_kg' => 'required|integer|between:1,1000',
            'composter_kg_co2_per_kg' => 'required|numeric|between:0.01,5',
        ],
        'cash_redeem_settings' => [
            'points_per_unit' => 'required|integer|min:1|max:100000',
            'rm_per_unit' => 'required|numeric|min:0.01|max:100000',
            'min_points' => 'required|integer|min:1|max:1000000',
        ],
    ];

    public function readLegacy(): array
    {
        // Only path() is called: export must also work before app_settings exists.
        $paths = [
            'reward_config' => app(RewardConfigService::class)->path(),
            'compactor_settings' => app(CompactorSettingsService::class)->path(),
            'platform_settings' => app(PlatformSettingsService::class)->path(),
            'cash_redeem_settings' => app(CashRedeemSettingsService::class)->path(),
        ];
        $settings = [];
        foreach ($paths as $key => $path) {
            if (file_exists($path)) {
                $contents = file_get_contents($path);
                if ($contents === false) {
                    throw new InvalidArgumentException('Cannot read legacy settings.');
                }
                $settings[$key] = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            }
        }

        return $this->validate(['version' => 1, 'settings' => $settings]);
    }

    public function validate(mixed $snapshot): array
    {
        if (!is_array($snapshot)
            || count($snapshot) !== 2
            || ($snapshot['version'] ?? null) !== 1
            || !isset($snapshot['settings'])
            || !is_array($snapshot['settings'])
            || array_diff(array_keys($snapshot['settings']), array_keys(self::RULES))) {
            throw new InvalidArgumentException('Invalid settings snapshot.');
        }

        foreach ($snapshot['settings'] as $key => $value) {
            if (!is_array($value)
                || array_diff(array_keys($value), array_keys(self::RULES[$key]))
                || Validator::make($value, self::RULES[$key])->fails()) {
                throw new InvalidArgumentException('Invalid settings snapshot.');
            }
            // Laravel accepts numeric strings. Store the validated scalar types
            // that strict service normalizers expect instead of discarding them.
            foreach ($value as $field => $scalar) {
                $snapshot['settings'][$key][$field] = str_contains(self::RULES[$key][$field], 'integer')
                    ? (int) $scalar
                    : (float) $scalar;
            }
        }

        return $snapshot;
    }
}
