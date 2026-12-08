<?php

namespace App\Support;

use App\Models\User;
use App\Services\SettingsStore;
use Illuminate\Support\Facades\Cache;

/**
 * Admin switch for the public landing page. Off (the default): the landing
 * page counts real data only. On: it counts real + demo data, and the page
 * labels the demo part as "Demonstration data (simulated)". Machine discovery,
 * dashboards, reports and money paths never look at this switch.
 */
final class LandingShowcase
{
    public const KEY = 'landing_showcase';
    public const DEFAULTS = ['enabled' => false, 'changed_by' => null, 'changed_at' => null];

    /** Cache keys of both public stats endpoints, per mode. */
    public const CACHE_KEYS = [
        'rvm:public_stats:real:v3', 'rvm:public_stats:showcase:v3',
        'rvm:platform_stats:real:v1', 'rvm:platform_stats:showcase:v1',
    ];

    /** @return array{enabled: bool, changed_by: ?int, changed_at: ?string} */
    public static function state(): array
    {
        $value = app(SettingsStore::class)->get(self::KEY);
        $state = array_merge(self::DEFAULTS, is_array($value) ? $value : []);
        $state['enabled'] = $state['enabled'] === true;
        return $state;
    }

    public static function enabled(): bool
    {
        return self::state()['enabled'];
    }

    public static function mode(): string
    {
        return self::enabled() ? 'showcase' : 'real';
    }

    /**
     * The caller owns the transaction and holds the actor lock; the audit rows
     * roll back with the setting.
     */
    public static function set(bool $on, User $admin): array
    {
        $store = app(SettingsStore::class);
        $before = array_merge(self::DEFAULTS, $store->initialize(self::KEY, self::DEFAULTS));
        $after = ['enabled' => $on, 'changed_by' => $admin->id, 'changed_at' => now()->toIso8601String()];
        $store->put(self::KEY, $after);
        AdminAudit::record($admin, 'landing_showcase_updated', 'settings', 0,
            $on ? 'Turned on landing page showcase (demo data shown with a label)' : 'Turned off landing page showcase (real data only)',
            ['before' => ['enabled' => $before['enabled'] === true], 'after' => ['enabled' => $on]],
            [$on ? 'landingShowcaseOn' : 'landingShowcaseOff', []]);
        return $after;
    }

    public static function forgetCaches(): void
    {
        foreach (self::CACHE_KEYS as $key) Cache::forget($key);
    }

    /** Adds every numeric leaf of $b to $a (same shape); other leaves keep $a's value. */
    public static function sum(array $a, array $b, int $precision = 3): array
    {
        foreach ($a as $key => $value) {
            if (is_array($value) && is_array($b[$key] ?? null)) {
                $a[$key] = self::sum($value, $b[$key], $precision);
            } elseif (in_array($key, ['year', 'month'], true)) {
                continue;
            } elseif (is_int($value) && is_int($b[$key] ?? null)) {
                $a[$key] = $value + $b[$key];
            } elseif (is_numeric($value) && is_numeric($b[$key] ?? null)) {
                $a[$key] = round((float) $value + (float) $b[$key], $precision);
            }
        }
        return $a;
    }
}
