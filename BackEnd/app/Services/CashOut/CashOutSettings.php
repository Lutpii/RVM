<?php

namespace App\Services\CashOut;

use App\Models\AdminLog;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\CashRedeemSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CashOutSettings
{
    private const DEFAULTS = [
        'points_per_unit' => 100,
        'rm_per_unit' => 0.10,
        'min_points' => 500,
        'daily_max_sen' => 5000,
        'payout_method' => 'manual',
        'confirmed' => false,
    ];

    /**
     * lock: true inside a write transaction (C50/X59). A plain read on TiDB returns the snapshot from
     * transaction start, so a rate saved or cash-out closed while the caller waited would be missed.
     */
    public function get(bool $lock = false): array
    {
        $row = $lock ? AppSetting::whereKey('cash_out')->lockForUpdate()->first() : AppSetting::find('cash_out');

        if (!$row && !app()->isProduction()) {
            $path = app(CashRedeemSettingsService::class)->path();
            if (is_file($path)) {
                $decoded = json_decode(file_get_contents($path), true);
                if (is_array($decoded)) {
                    $validator = Validator::make($decoded, $this->rules());
                    if ($validator->passes()) {
                        $value = array_replace(self::DEFAULTS, $validator->validated(), ['confirmed' => false]);
                        $row = AppSetting::firstOrCreate(['key' => 'cash_out'], [
                            'value' => $this->normalise($value), 'version' => 1,
                        ]);
                    }
                }
            }
        }

        return array_merge($this->normalise($row?->value ?? $this->legacyDraft()), ['version' => $row?->version ?? 1]);
    }

    /**
     * Before the first save, show the old cash-redeem rate (kept by the admin settings
     * store under cash_redeem_settings) as an unsaved, closed draft. Nothing is written.
     */
    private function legacyDraft(): array
    {
        $legacy = AppSetting::find('cash_redeem_settings')?->value;
        if (is_array($legacy)) {
            $validator = Validator::make($legacy, $this->rules());
            if ($validator->passes()) {
                return array_replace(self::DEFAULTS, $validator->validated(), ['confirmed' => false]);
            }
        }

        return self::DEFAULTS;
    }

    public function save(array $values, User $admin): array
    {
        return $this->persist($values, $admin);
    }

    /** Keep actorless legacy callers working without confirming an unapproved rate. */
    public function saveLegacy(array $values): void
    {
        $this->persist($values, null);
    }

    public function isOpen(?array $settings = null): bool
    {
        return !app()->isProduction() || ($settings ?? $this->get())['confirmed'];
    }

    public function sensPerPoints(int $points): int
    {
        $settings = $this->get();

        return intdiv($points, $settings['points_per_unit']) * (int) round($settings['rm_per_unit'] * 100);
    }

    private function persist(array $values, ?User $admin): array
    {
        $validated = Validator::make($values, $this->rules())->validate();

        return DB::transaction(function () use ($validated, $admin) {
            // X66: the admin_logs insert below locks the admin's user row through its FK. Take that lock
            // first so this path, like create(), goes user -> settings and the two cannot deadlock.
            if ($admin) {
                // X77: the authenticated model may be stale. Authorise from the locked row so a demotion or
                // suspension committed while this waited cannot change the rate or open cash-out.
                $actor = User::whereKey($admin->id)->lockForUpdate()->first();
                abort_unless($actor && $actor->role === 'admin' && $actor->account_status !== 'suspended', 403);
            }
            $initial = $this->get();
            unset($initial['version']);
            // Seed once, then serialise all saves so versions cannot be lost on concurrent updates.
            DB::table('app_settings')->insertOrIgnore([
                'key' => 'cash_out', 'value' => json_encode($initial, JSON_THROW_ON_ERROR),
                'version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $row = AppSetting::whereKey('cash_out')->lockForUpdate()->firstOrFail();
            $value = array_replace($row->value, $validated);
            if ($admin) {
                $value['confirmed'] = true;
            }
            $row->value = $this->normalise($value);
            $row->version++;
            $row->save();
            $saved = array_merge($row->value, ['version' => $row->version]);

            if ($admin) {
                AdminLog::create([
                    'admin_id' => $admin->id, 'action' => 'cash_out_settings_updated',
                    'target_type' => 'system', 'target_id' => 0,
                    'details' => json_encode([
                        'message' => 'Updated cash-out settings', 'message_key' => 'cashSettings',
                        'params' => (object) [], 'settings' => $saved,
                    ], JSON_THROW_ON_ERROR),
                ]);
            }

            return $saved;
        });
    }

    private function rules(): array
    {
        return [
            'points_per_unit' => 'required|integer|min:1|max:100000',
            'rm_per_unit' => 'required|numeric|min:0.01|max:100000',
            'min_points' => 'required|integer|min:1|max:1000000',
            'daily_max_sen' => 'sometimes|integer|min:100|max:4294967295',
            'payout_method' => 'sometimes|in:manual',
        ];
    }

    private function normalise(array $value): array
    {
        $value = array_replace(self::DEFAULTS, $value);

        return [
            'points_per_unit' => (int) $value['points_per_unit'],
            'rm_per_unit' => (float) $value['rm_per_unit'],
            'min_points' => (int) $value['min_points'],
            'daily_max_sen' => (int) $value['daily_max_sen'],
            'payout_method' => $value['payout_method'],
            'confirmed' => (bool) $value['confirmed'],
        ];
    }
}
