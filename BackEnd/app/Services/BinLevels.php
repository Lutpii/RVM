<?php

namespace App\Services;

use App\Models\{RvmMachine, SessionItem, User};
use App\Support\{AdminAudit, BinSimulation, OpsPause};
use Illuminate\Support\Facades\{DB, Validator};

class BinLevels
{
    public const FIELDS = ['aluminum_level', 'plastic_level', 'glass_level', 'paper_level'];

    public function addAccepted(RvmMachine $machine, string $material, float $increment, string $eventKey): void
    {
        if (!array_key_exists($material, BinSimulation::DEFAULTS) || !is_finite($increment) || $increment <= 0 || $increment > 100 || round($increment, 2) !== $increment || $eventKey === '') {
            throw new \InvalidArgumentException('Invalid simulated bin event');
        }
        DB::transaction(function () use ($machine, $material, $increment, $eventKey) {
            // Callers already hold the ops barrier and ordered owner/item locks.
            // The machine lock serializes increment snapshots and replay checks.
            $bin = RvmMachine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            // Durable event state uses the existing primary-keyed JSON store;
            // never scan the growing audit log for each accepted item.
            $stateKey = 'bin:'.hash('sha224', $eventKey);
            $canonicalHash = hash('sha256', json_encode(['machine_id' => $bin->id, 'material' => $material], JSON_THROW_ON_ERROR));
            $store = app(SettingsStore::class);
            $prior = $store->get($stateKey);
            if ($prior) {
                abort_unless($prior['event_key'] === $eventKey && hash_equals($prior['canonical_hash'], $canonicalHash), 409);
                return; // the original configuration snapshot wins on replay
            }
            $field = $material.'_level';
            $before = (float) $bin->$field;
            // Temporary pre-admission cap; Phase 6 may not deploy before 17b.
            $after = min(100.0, round($before + $increment, 2));
            $snapshot = ['event_key' => $eventKey, 'canonical_hash' => $canonicalHash, 'machine_id' => $bin->id, 'material' => $material,
                'increment' => $increment, 'before' => $before, 'after' => $after];
            $winner = $store->initialize($stateKey, $snapshot);
            abort_unless($winner['event_key'] === $eventKey && hash_equals($winner['canonical_hash'], $canonicalHash), 409);
            $bin->update([$field => $after]);
            app(BinAlerts::class)->evaluate($bin);
            DB::table('operational_audit_logs')->insert(['principal' => 'bin-simulation', 'actor_id' => null,
                'action' => 'bin_accepted', 'created_at' => now(), 'details' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
        }, 3);
    }

    public function set(RvmMachine $machine, array $levels, User $actor, string $kind = 'edit', ?string $scope = null): void
    {
        $levels = Validator::make($levels, array_fill_keys(self::FIELDS,
            ['sometimes', 'required', 'numeric', 'min:0', 'max:100', 'decimal:0,2']))->validate();
        DB::transaction(function () use ($machine, $levels, $actor, $kind, $scope) {
            OpsPause::assertOpen();
            $actor = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->isAdminRole() && $actor->account_status !== 'suspended', 403);
            $unresolved = SessionItem::where('machine_id', $machine->id)
                ->whereIn('status', [SessionItem::CAPTURED, SessionItem::CLASSIFIED, SessionItem::DEPOSIT_PENDING, SessionItem::DROPPED, SessionItem::NEEDS_CHECK])
                ->orderBy('id')->lockForUpdate()->get(['id']);
            $bin = RvmMachine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            if ($scope !== null) abort_unless($scope !== 'quarantine' && $bin->is_demo === ($scope === 'demo'), 404);
            $before = array_map(fn ($field) => (float) $bin->$field, array_combine(self::FIELDS, self::FIELDS));
            $after = array_replace($before, array_map(fn ($n) => (float) $n, $levels));
            $decrease = collect($after)->contains(fn ($n, $field) => $n < $before[$field]);
            // DSME has no trustworthy non-moving chamber proof before 17b4.
            abort_if($decrease && ($unresolved->isNotEmpty() || (!$bin->is_demo && $bin->machine_code === 'RVM-DSME')), 409, __('messages.bin_decrease_unverified'));
            if ($after === $before) return;
            $bin->update($after);
            app(BinAlerts::class)->evaluate($bin);
            AdminAudit::record($actor, $kind === 'pickup' ? 'bin_pickup' : 'update_bin_levels', 'machine', $bin->id, "Bin levels updated for {$bin->name}",
                ['before' => $before, 'after' => $after, 'kind' => $kind === 'pickup' ? 'pickup' : ($decrease ? 'decrease' : 'edit'), 'demo' => (bool) $bin->is_demo], [$kind === 'pickup' ? 'binPickup' : 'binLevels', ['name' => $bin->name]]);
        }, 3);
        $machine->refresh();
    }
}
