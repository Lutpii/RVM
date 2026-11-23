<?php
// BackEnd/app/Services/CompactorSettingsService.php
namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\DB;

// 2-bin DSME machine capacities and its independent per-item points.
class CompactorSettingsService
{
    public const MATERIALS = ['plastic', 'aluminum'];
    public const MIN = 1;
    public const MAX = 10;
    public const POINTS_MIN = 0;
    public const POINTS_MAX = 9999;

    private const DEFAULTS = ['plastic' => 3, 'aluminum' => 3];

    public function path(): string
    {
        return storage_path('app/' . (config('rewards.compactor_settings_filename') ?: 'compactor_settings.json'));
    }

    public function __construct(private SettingsStore $store, private RewardConfigService $rewards)
    {
    }

    /** @return array{plastic: int, aluminum: int, points_plastic: int, points_aluminum: int} */
    public function load(): array
    {
        // Fast path: a complete row needs no lock. Kiosk sessions read the
        // capacity on every item, so only the one-time upgrade takes a lock.
        $current = $this->store->get('compactor_settings');
        if ($current !== null && $this->validPoints($current['points_plastic'] ?? null)
            && $this->validPoints($current['points_aluminum'] ?? null)) {
            return $this->normalize($current);
        }

        return DB::transaction(function () {
            // Serialize the one-time upgrade of existing capacity-only rows.
            // A current read also observes another initializer's committed value.
            $stored = AppSetting::query()->whereKey('compactor_settings')->lockForUpdate()->first()?->value;
            if ($stored === null) {
                $path = $this->path();
                $legacy = file_exists($path) ? json_decode(file_get_contents($path), true) : null;
                $stored = $this->store->initialize('compactor_settings', $this->normalize(is_array($legacy) ? $legacy : null));
            }

            $settings = $this->normalize($stored);
            foreach (self::MATERIALS as $material) {
                if (!$this->validPoints($stored['points_' . $material] ?? null)) {
                    // Persist on first load, even if the admin never presses Save.
                    $this->store->put('compactor_settings', $settings);
                    break;
                }
            }

            return $settings;
        }, 3);
    }

    private function validPoints(mixed $value): bool
    {
        return is_int($value) && $value >= self::POINTS_MIN && $value <= self::POINTS_MAX;
    }

    private function normalize(?array $stored): array
    {
        $settings = self::DEFAULTS;
        $rewardConfig = null;
        foreach (self::MATERIALS as $material) {
            $value = $stored[$material] ?? null;
            if (is_int($value) && $value >= self::MIN && $value <= self::MAX) {
                $settings[$material] = $value;
            }

            $pointKey = 'points_' . $material;
            $points = $stored[$pointKey] ?? null;
            if (!$this->validPoints($points)) {
                $rewardConfig ??= $this->rewards->load();
                $seed = $rewardConfig[$material] ?? null;
                // Ultra RVM's random fallback must never affect Compactor rewards.
                $points = is_int($seed) || is_string($seed)
                    ? filter_var($seed, FILTER_VALIDATE_INT)
                    : false;
                if (!$this->validPoints($points)) {
                    $points = $this->rewards->defaultPointsFor($material);
                }
            }
            $settings[$pointKey] = $points;
        }
        return $settings;
    }

    public function save(array $settings): void
    {
        // Existing capacity-only callers keep the independent points snapshot.
        $clean = $this->load();
        foreach (self::MATERIALS as $material) {
            $clean[$material] = (int) $settings[$material];
            $pointKey = 'points_' . $material;
            if (array_key_exists($pointKey, $settings)) {
                $clean[$pointKey] = (int) $settings[$pointKey];
            }
        }
        $this->store->put('compactor_settings', $clean);
    }

    // Max for one material, or null for a material without a bin.
    public function capacityFor(string $material): ?int
    {
        return in_array($material, self::MATERIALS, true) ? $this->load()[$material] : null;
    }
}
