<?php

namespace App\Support;

use App\Models\AdminLog;
use App\Models\User;
use App\Services\SettingsStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class DemoRoleFlag
{
    private const DEFAULTS = ['enabled' => false, 'allow_user_ids' => [], 'ticks_enabled' => false];

    public static function enabled(): bool
    {
        return (bool) (app(SettingsStore::class)->get('demo_role')['enabled'] ?? false);
    }

    public static function allows(User $user): bool
    {
        $settings = app(SettingsStore::class)->get('demo_role') ?? self::DEFAULTS;
        $ids = $settings['allow_user_ids'] ?? [];
        return (bool) ($settings['enabled'] ?? false)
            && ($ids === [] || in_array((int) $user->id, $ids, true));
    }

    public static function ticksEnabled(): bool
    {
        $settings = app(SettingsStore::class)->get('demo_role') ?? self::DEFAULTS;
        return (bool) ($settings['enabled'] ?? false) && (bool) ($settings['ticks_enabled'] ?? false);
    }

    public static function set(array $changes, ?User $actor, string $principal): void
    {
        $data = Validator::make(['changes' => $changes, 'principal' => $principal], [
            'principal' => 'required|string|max:100',
            'changes' => 'array:enabled,allow_user_ids,ticks_enabled',
            'changes.enabled' => 'sometimes|required|boolean',
            'changes.allow_user_ids' => 'sometimes|array',
            'changes.allow_user_ids.*' => 'required|integer|min:1|distinct',
            'changes.ticks_enabled' => 'sometimes|required|boolean',
        ])->validate()['changes'];

        DB::transaction(function () use ($data, $actor, $principal) {
            if ($actor) {
                $actor = User::whereKey($actor->id)->lockForUpdate()->first();
                abort_unless($actor && $actor->isAdminRole() && $actor->account_status !== 'suspended', 403);
            }
            $store = app(SettingsStore::class);
            $before = $store->initialize('demo_role', self::DEFAULTS);
            $after = array_replace(self::DEFAULTS, $before, $data);
            $after['enabled'] = (bool) $after['enabled'];
            $after['ticks_enabled'] = (bool) $after['ticks_enabled'];
            $after['allow_user_ids'] = array_map('intval', $after['allow_user_ids']);
            $store->put('demo_role', $after);
            $details = json_encode(['before' => $before, 'after' => $after], JSON_THROW_ON_ERROR);
            DB::table('operational_audit_logs')->insert(['principal' => $principal, 'actor_id' => $actor?->id,
                'action' => 'demo_role_updated', 'details' => $details, 'created_at' => now()]);
            if ($actor) AdminLog::create(['admin_id' => $actor->id, 'action' => 'demo_role_updated',
                'target_type' => 'system', 'target_id' => 0, 'details' => $details]);
        });
    }
}
