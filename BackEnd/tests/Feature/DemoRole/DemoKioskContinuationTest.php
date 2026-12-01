<?php

namespace Tests\Feature\DemoRole;

use App\Models\{PointsHistory, Transaction};
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

class DemoKioskContinuationTest extends DemoMachineTestCase
{
    public function test_continuation_uses_the_locked_current_role_after_a_role_change(): void
    {
        $u = $this->member('demo'); $stale = clone $u; $m = $this->machine(true);
        $u->forceFill(['account_role' => 'user'])->save();
        $qr = $this->qr($u, $m, 'pending'); Sanctum::actingAs($stale);
        $this->postJson('/api/qr/scan', ['token' => $qr->qr_token])->assertOk()->assertExactJson(['continuation' => 'kiosk']);
        Sanctum::actingAs($stale);
        $this->postJson('/api/sessions/start', ['qr_token' => $qr->qr_token])->assertOk()->assertExactJson(['continuation' => 'kiosk']);
    }

    public function test_user_scan_of_demo_kiosk_gets_continuation_only(): void
    {
        $u = $this->member(); $m = $this->machine(true); $qr = $this->qr($u, $m, 'pending'); Sanctum::actingAs($u);
        $this->postJson('/api/qr/scan', ['token' => $qr->qr_token])->assertOk()->assertExactJson(['continuation' => 'kiosk']);
        $this->assertSame($u->id, $qr->fresh()->scanned_by); $this->assertNotNull($qr->fresh()->kiosk_token);
        $this->postJson('/api/sessions/start', ['qr_token' => $qr->qr_token])->assertOk()->assertExactJson(['continuation' => 'kiosk']);
        $this->assertSame('none', $m->sessions()->sole()->credit_currency);
    }

    public function test_phone_never_sees_demo_session(): void
    {
        $u = $this->member(); $demo = $this->makeSession($u, $this->machine(true));
        $real = $this->makeSession($u, $this->machine());
        foreach ([$demo, $real] as $s) {
            $tx = Transaction::create(['session_id' => $s->id, 'user_id' => $u->id, 'machine_id' => $s->machine_id,
                'material_selected' => 'plastic', 'is_valid' => true, 'points_earned' => 5]);
            PointsHistory::create(['user_id' => $u->id, 'session_id' => $s->id, 'transaction_id' => $tx->id,
                'type' => 'earned', 'points_change' => 5, 'balance_after' => 25, 'description' => 'Recycling']);
        }
        Sanctum::actingAs($u);
        $this->getJson('/api/user/active-session')->assertOk()->assertJsonPath('session.session_code', $real->session_code);
        $this->getJson('/api/user/sessions')->assertOk()->assertJsonCount(1, 'sessions.data')->assertJsonPath('sessions.data.0.id', $real->id);
        $this->getJson('/api/user/points-history?platform=1')->assertOk()->assertJsonCount(1, 'history.data')->assertJsonPath('history.data.0.session_id', $real->id);
        foreach (['', '/summary', '/status'] as $suffix) $this->getJson('/api/sessions/'.$demo->session_code.$suffix)->assertNotFound();
        $this->postJson('/api/sessions/'.$demo->session_code.'/end')->assertNotFound();
    }

    public function test_phone_cannot_drive_items_of_a_hidden_session(): void
    {
        $u = $this->member(); $s = $this->makeSession($u, $this->machine(true));
        $item = $s->items()->create(['machine_id' => $s->machine_id, 'user_id' => $u->id,
            'status' => \App\Models\SessionItem::CLASSIFIED, 'material' => 'plastic', 'confidence' => 0.9,
            'is_mock' => true, 'image_path' => 'captures/x.jpg', 'quoted_points' => 5]);
        Sanctum::actingAs($u);
        $payload = ['session_code' => $s->session_code, 'item_id' => $item->id];
        foreach (['capture-image', 'classify', 'weigh', 'complete', 'reject'] as $step) {
            $this->postJson('/api/transactions/' . $step, $payload)->assertNotFound()
                ->assertJsonMissingPath('simulated_points');
        }
        $this->assertSame(\App\Models\SessionItem::CLASSIFIED, $item->fresh()->status);
        $this->assertSame(0, Transaction::count());
    }

    public function test_converted_account_phone_hides_old_demo_sessions(): void
    {
        $u = $this->member('demo'); $s = $this->makeSession($u, $this->machine(true));
        $u->forceFill(['account_role' => 'user'])->save(); Sanctum::actingAs($u);
        $this->getJson('/api/user/active-session')->assertOk()->assertJsonPath('session', null);
        $this->getJson('/api/user/sessions')->assertOk()->assertJsonCount(0, 'sessions.data');
        $this->getJson('/api/sessions/'.$s->session_code)->assertNotFound();
        // Classified quarantine on a real machine must also stay hidden.
        $real = $this->makeSession($u, $this->machine());
        DB::table('demo_data_annotations')->insert(['entity_type' => 'recycling_sessions', 'entity_id' => $real->id,
            'classification' => 'quarantine', 'revision' => 1, 'reason' => 'Unknown origin', 'created_at' => now()]);
        $this->getJson('/api/user/sessions')->assertOk()->assertJsonCount(0, 'sessions.data');
    }

    public function test_start_refused_on_maintenance_machine(): void
    {
        $u = $this->member(); $m = $this->machine(true, ['status' => 'maintenance']); $qr = $this->qr($u, $m, 'pending'); Sanctum::actingAs($u);
        $this->postJson('/api/qr/scan', ['token' => $qr->qr_token])->assertStatus(400);
        $this->assertNull($qr->fresh()->kiosk_token);
        $this->start($u, $m)->assertStatus(400);
    }

    public function test_kiosk_token_still_reads_receipt(): void
    {
        $u = $this->member(); $m = $this->machine(true); $s = $this->makeSession($u, $m); $qr = $this->qr($u, $m);
        $this->withHeader('X-Kiosk-Token', $qr->kiosk_token);
        $this->getJson('/api/sessions/'.$s->session_code)->assertOk()->assertJsonPath('session.session_code', $s->session_code);
        $this->getJson('/api/sessions/'.$s->session_code.'/summary')->assertOk()->assertJsonPath('summary.session_code', $s->session_code);
    }

    public function test_guessed_ids_get_neutral_404(): void
    {
        $u = $this->member(); $s = $this->makeSession($u, $this->machine(true)); Sanctum::actingAs($u);
        $this->assertSame($this->getJson('/api/sessions/UNKNOWN')->assertNotFound()->json(),
            $this->getJson('/api/sessions/'.$s->session_code)->assertNotFound()->json());
        $qr = $this->qr($u, $this->machine());
        $this->postJson('/api/sessions/start', ['qr_token' => $qr->qr_token])->assertStatus(409)
            ->assertJsonPath('code', 'session_already_active')->assertJsonMissingPath('machine_name')->assertJsonMissingPath('session_code');
        $pending = $this->qr($u, $this->machine(), 'pending');
        $this->postJson('/api/qr/scan', ['token' => $pending->qr_token])->assertStatus(409)
            ->assertJsonPath('code', 'session_already_active')->assertJsonMissingPath('machine_name');
        $this->assertNull($pending->fresh()->kiosk_token);
    }
}
