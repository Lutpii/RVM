<?php

namespace Tests\Feature\Security;

use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\User;
use App\Support\RealMachineGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class RealMachineGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_gate_allows_demo_session_without_key(): void
    {
        $session = $this->makeSession($this->machine('demo', true));
        $this->assertTrue($session->fresh()->is_demo);
        $this->assertTrue((new RealMachineGate)->allows(Request::create('/'), $session));
    }

    public function test_gate_refuses_real_session_without_key(): void
    {
        config(['rvm.machine_auth_enforce' => false]);
        $session = $this->makeSession($this->machine('real'));
        $request = Request::create('/');
        $request->headers->set('Authorization', 'Bearer test-user-token');
        $request->headers->set('X-Kiosk-Token', 'test-kiosk-token');

        $gate = new RealMachineGate;
        $this->assertNull($gate->machineFor($request));
        $this->assertFalse($gate->allows($request, $session));
    }

    public function test_gate_refuses_key_of_another_machine(): void
    {
        $session = $this->makeSession($this->machine('real'));
        $this->machine('other');
        $this->assertFalse((new RealMachineGate)->allows($this->request('other-key'), $session));
    }

    public function test_gate_allows_matching_key(): void
    {
        $machine = $this->machine('real');
        $session = $this->makeSession($machine);
        $gate = new RealMachineGate;
        $request = $this->request('real-key');

        $this->assertTrue($gate->machineFor($request)->is($machine));
        $this->assertTrue($gate->allows($request, $session));
    }

    public function test_gate_refuses_invalid_key_and_spoofed_request_machine(): void
    {
        $machine = $this->machine('real');
        $session = $this->makeSession($machine);
        $request = $this->request('wrong-key');
        $request->attributes->set('machine', $machine);
        $gate = new RealMachineGate;

        $this->assertNull($gate->machineFor($request));
        $this->assertFalse($gate->allows($request, $session));
    }

    public function test_gate_refuses_non_rvm_machine_key(): void
    {
        $machine = $this->machine('compactor', false, 'compactor');
        $gate = new RealMachineGate;
        $request = $this->request('compactor-key');

        $this->assertNull($gate->machineFor($request));
        $this->assertFalse($gate->allows($request, $this->makeSession($machine)));
    }

    public function test_demo_machine_key_cannot_authorise_a_real_session(): void
    {
        $machine = $this->machine('real');
        $session = $this->makeSession($machine);
        $machine->update(['is_demo' => true]);
        $this->assertFalse($session->fresh()->is_demo);
        $gate = new RealMachineGate;
        $request = $this->request('real-key');

        $this->assertNull($gate->machineFor($request));
        $this->assertFalse($gate->allows($request, $session));
    }

    private function request(string $key): Request
    {
        $request = Request::create('/');
        $request->headers->set('X-Machine-Key', $key);
        return $request;
    }

    private function machine(string $code, bool $demo = false, string $type = 'rvm'): RvmMachine
    {
        $machine = RvmMachine::create([
            'machine_code' => 'GATE-' . $code, 'name' => $code,
            'location_name' => 'Test lobby', 'status' => 'active',
            'machine_type' => $type, 'is_demo' => $demo,
        ]);
        $machine->forceFill(['api_key_hash' => hash('sha256', $code . '-key')])->save();
        return $machine;
    }

    private function makeSession(RvmMachine $machine): RecyclingSession
    {
        $user = User::create([
            'name' => 'Gate user', 'email' => 'gate@example.test',
            'role' => 'user', 'is_verified' => true,
        ]);
        return RecyclingSession::create([
            'session_code' => 'GATE-SESSION', 'user_id' => $user->id,
            'machine_id' => $machine->id, 'status' => 'active',
        ]);
    }
}
