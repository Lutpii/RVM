<?php

namespace App\Models\Concerns;

use App\Models\RvmMachine;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

trait RecordsMachineActivity
{
    protected ?User $activityOwner = null;

    // Include the insert in the same transaction as the machine counter, even
    // for generator/model callers without an enclosing service transaction.
    protected function performInsert(Builder $query)
    {
        return $this->getConnection()->transaction(function () use ($query) {
            // Inserts with an owner also take user foreign-key locks. Lock that
            // owner first; anonymous platform activity has no user row to lock.
            $this->activityOwner = $this->user_id === null ? null
                : User::on($this->getConnectionName())->whereKey($this->user_id)->lockForUpdate()->firstOrFail();
            $machine = RvmMachine::on($this->getConnectionName())->whereKey($this->machine_id)->lockForUpdate()->firstOrFail();
            // This safety counter must not touch the machine's operational
            // fields or updated_at (including when generators use real machines).
            $machine->newQuery()->whereKey($machine->getKey())->toBase()->increment('activity_count');
            $this->snapshotMachine($machine);
            return parent::performInsert($query);
        });
    }

    protected function snapshotMachine(RvmMachine $machine): void
    {
        // Platform batch/deposit records are always simulated.
    }
}
