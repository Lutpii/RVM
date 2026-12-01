<?php

namespace App\Support;

use App\Exceptions\PausedForMaintenance;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\SettingsStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use LogicException;

final class OpsPause
{
    /** A fast hint only; admissions must also take the transaction barrier. */
    public static function active(): bool
    {
        return (bool) (AppSetting::whereKey('ops')->first()?->value['paused'] ?? false);
    }

    /** First statement of each admitted writer's transaction, before owner locks. */
    public static function assertOpen(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('OpsPause::assertOpen requires an active transaction.');
        }
        // Atomic initialization also handles the very first admission after deploy.
        // The current FOR UPDATE read sees a pause committed during a lock wait.
        $state = app(SettingsStore::class)->initialize('ops', ['paused' => false]);
        if ($state['paused'] ?? false) throw new PausedForMaintenance();
    }

    public static function set(bool $on, ?User $actor, string $principal): void
    {
        Validator::make(['principal' => $principal], ['principal' => 'required|string|max:100'])->validate();
        DB::transaction(function () use ($on, $actor, $principal) {
            $store = app(SettingsStore::class);
            $before = $store->initialize('ops', ['paused' => false]);
            if ($actor) {
                $actor = User::whereKey($actor->id)->lockForUpdate()->first();
                abort_unless($actor && $actor->isAdminRole() && $actor->account_status !== 'suspended', 403);
            }
            $after = ['paused' => $on];
            $store->put('ops', $after);
            DB::table('operational_audit_logs')->insert([
                'principal' => $principal, 'actor_id' => $actor?->id,
                'action' => $on ? 'ops_paused' : 'ops_resumed',
                'details' => json_encode(['before' => $before, 'after' => $after], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });
    }
}
