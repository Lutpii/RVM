<?php

namespace App\Support;

use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use Illuminate\Http\Request;

class RealMachineGate
{
    public function machineFor(Request $r): ?RvmMachine
    {
        $key = (string) $r->header('X-Machine-Key', '');
        if ($key === '') {
            return null;
        }

        return RvmMachine::rvmOnly()
            ->where('is_demo', false)
            ->where('api_key_hash', hash('sha256', $key))
            ->first();
    }

    public function allows(Request $r, RecyclingSession $s): bool
    {
        if ($s->is_demo) {
            return true;
        }

        $machine = $this->machineFor($r);
        return $machine !== null && $machine->id === $s->machine_id;
    }
}
