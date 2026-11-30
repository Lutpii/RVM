<?php

namespace Tests\Feature\Security;

use App\Models\QrSession;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SessionStartBindingTest extends TestCase
{
    use RefreshDatabase;

    private function machine(): RvmMachine
    {
        return RvmMachine::create(['machine_code' => uniqid('QR-'), 'name' => 'QR kiosk', 'status' => 'active']);
    }

    private function user(): User
    {
        return User::create(['name' => 'QR user', 'email' => uniqid() . '@test.local', 'is_verified' => true]);
    }

    private function qr(User $u, RvmMachine $m, array $extra = []): QrSession
    {
        return QrSession::create($extra + ['machine_id' => $m->id, 'qr_token' => uniqid('QR'),
            'kiosk_token' => bin2hex(random_bytes(32)), 'scanned_by' => $u->id,
            'status' => 'scanned', 'expires_at' => now()->addHour()]);
    }

    public function test_session_start_refuses_qr_of_other_user_or_machine(): void
    {
        $u = $this->user(); $m = $this->machine();
        $wrongUser = $this->qr($this->user(), $m);
        $wrongMachine = $this->qr($u, $this->machine());
        Sanctum::actingAs($u);
        foreach ([$wrongUser->qr_token, $wrongMachine->qr_token, 'missing'] as $token) {
            $this->postJson('/api/sessions/start', ['machine_id' => $m->id, 'qr_token' => $token])
                ->assertForbidden()->assertJsonPath('code', 'qr_mismatch');
        }
        $this->assertDatabaseCount('recycling_sessions', 0);
    }

    public function test_phone_start_accepts_own_live_scanned_qr_without_machine_key(): void
    {
        $u = $this->user(); $m = $this->machine(); $qr = $this->qr($u, $m);
        Sanctum::actingAs($u);
        $this->postJson('/api/sessions/start', ['machine_id' => $m->id, 'qr_token' => $qr->qr_token])->assertOk();
        $this->assertDatabaseHas('recycling_sessions', ['user_id' => $u->id, 'machine_id' => $m->id]);
    }

    public function test_pending_expired_and_revoked_qrs_cannot_start_sessions(): void
    {
        $u = $this->user(); $m = $this->machine();
        Sanctum::actingAs($u);
        foreach ([['status' => 'pending'], ['status' => 'expired'], ['expires_at' => now()->subSecond()]] as $extra) {
            $qr = $this->qr($u, $m, $extra);
            $this->postJson('/api/sessions/start', ['machine_id' => $m->id, 'qr_token' => $qr->qr_token])
                ->assertForbidden()->assertJsonPath('code', 'qr_mismatch');
        }
        $this->assertDatabaseCount('recycling_sessions', 0);
    }

    public function test_kiosk_grant_cannot_access_same_users_session_on_another_machine(): void
    {
        $u = $this->user(); $a = $this->machine(); $b = $this->machine(); $qr = $this->qr($u, $a);
        $s = RecyclingSession::create(['session_code' => 'OTHER-MACHINE', 'user_id' => $u->id,
            'machine_id' => $b->id, 'status' => 'active', 'started_at' => now()]);
        $this->withHeader('X-Kiosk-Token', $qr->kiosk_token);
        $this->getJson('/api/sessions/' . $s->session_code)->assertForbidden();
        $this->postJson('/api/sessions/' . $s->session_code . '/end')->assertForbidden();
        $this->postJson('/api/transactions/capture-image', ['session_code' => $s->session_code])->assertForbidden();
        $this->postJson('/api/sessions/start', ['machine_id' => $b->id, 'qr_token' => $this->qr($u, $b)->qr_token])
            ->assertForbidden();
        $this->assertSame('active', $s->fresh()->status);
    }

    public function test_kiosk_grant_accepts_its_own_machine_session(): void
    {
        $u = $this->user(); $m = $this->machine(); $qr = $this->qr($u, $m);
        $this->withHeader('X-Kiosk-Token', $qr->kiosk_token);
        $code = $this->postJson('/api/sessions/start', ['machine_id' => $m->id, 'qr_token' => $qr->qr_token])
            ->assertOk()->json('session_code');
        $this->getJson('/api/sessions/' . $code)->assertOk();
    }

    public function test_kiosk_grant_checks_route_and_body_session_independently(): void
    {
        $u = $this->user(); $a = $this->machine(); $b = $this->machine(); $qr = $this->qr($u, $a);
        foreach ([$a, $b] as $m) {
            RecyclingSession::create(['session_code' => 'BOUND-' . $m->id, 'user_id' => $u->id,
                'machine_id' => $m->id, 'status' => 'active', 'started_at' => now()]);
        }
        $this->withHeader('X-Kiosk-Token', $qr->kiosk_token);
        $this->postJson('/api/sessions/BOUND-' . $b->id . '/end', ['session_code' => 'BOUND-' . $a->id])
            ->assertForbidden();
        $this->assertSame('active', RecyclingSession::where('session_code', 'BOUND-' . $b->id)->sole()->status);
    }

    public function test_kiosk_grant_refuses_a_different_machine_key_even_with_a_bearer(): void
    {
        $u = $this->user(); $a = $this->machine(); $b = $this->machine(); $qr = $this->qr($u, $a);
        $b->forceFill(['api_key_hash' => hash('sha256', 'other-key')])->save();
        Sanctum::actingAs($u);
        $this->withHeaders(['X-Kiosk-Token' => $qr->kiosk_token, 'X-Machine-Key' => 'other-key']);
        $this->postJson('/api/sessions/start', ['machine_id' => $a->id, 'qr_token' => $qr->qr_token])->assertForbidden();
        $this->assertDatabaseCount('recycling_sessions', 0);
    }
}
