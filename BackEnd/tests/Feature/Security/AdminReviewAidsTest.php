<?php

namespace Tests\Feature\Security;

use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Models\RewardRedemption;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminReviewAidsTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Feature\CashOut\MakesRedemptions;

    private User $admin;
    private User $user;

    protected function beforeRefreshingDatabase(): void
    {
        // Runs before migrate:fresh: never refresh a database outside rvm_db_test_*.
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-11-30 00:30:00', 'Asia/Kuala_Lumpur'));
        config(['rvm.high_earning_points_7d' => 1000]);
        $this->admin = User::create(['name' => 'Review Admin', 'role' => 'admin', 'is_verified' => true]);
        $this->user = User::create(['name' => 'Review User', 'role' => 'user', 'total_points' => 700]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function payout(User $user): RewardRedemption
    {
        return $this->realRedemption(['user_id' => $user->id, 'reward_name' => 'Cash Redemption',
            'points_spent' => 500, 'amount_sen' => 500, 'cash_amount_rm' => '5.00',
            'ewallet_provider' => 'GrabPay', 'ewallet_account' => '60123456789',
            'destination_type' => 'ewallet', 'payout_status' => 'pending',
            'payout_method' => 'manual', 'provenance' => 'live']);
    }

    private function history(User $user, int $points, string $type, string $time, string $description = 'Review fixture'): void
    {
        $row = PointsHistory::create(['user_id' => $user->id, 'points_change' => $points,
            'balance_after' => 700, 'type' => $type, 'description' => $description]);
        $row->forceFill(['created_at' => Carbon::parse($time, 'Asia/Kuala_Lumpur')])->save();
    }

    public function test_queue_marks_high_earning_requests(): void
    {
        $request = $this->payout($this->user);
        $low = User::create(['name' => 'Low Earner', 'role' => 'user']);
        $this->payout($low);
        $none = User::create(['name' => 'No Earnings', 'role' => 'user']);
        $this->payout($none);
        $this->history($this->user, 600, 'earned', '2026-11-23 00:30:00');
        $this->history($this->user, 400, 'earned', '2026-11-30 00:30:00');
        $this->history($this->user, 2000, 'earned', '2026-11-23 00:29:59');
        $this->history($this->user, 3000, 'earned', '2026-11-30 00:30:01');
        $this->history($low, 999, 'earned', '2026-11-29 08:00:00');
        Sanctum::actingAs($this->admin);
        $rows = collect($this->getJson('/api/admin/cash-outs')->assertOk()->json('cash_outs.data'))->keyBy('user.id');
        $this->assertArrayHasKey('earned_points_7d', $rows[$this->user->id]);
        $this->assertSame(1000, $rows[$this->user->id]['earned_points_7d']);
        $this->assertTrue($rows[$this->user->id]['high_earning']);
        $this->assertSame(999, $rows[$low->id]['earned_points_7d']);
        $this->assertFalse($rows[$low->id]['high_earning']);
        $this->assertSame(0, $rows[$none->id]['earned_points_7d']);
        $this->assertFalse($rows[$none->id]['high_earning']);
        config(['rvm.high_earning_points_7d' => 1001]);
        $this->getJson('/api/admin/cash-outs/'.$request->id)->assertOk()
            ->assertJsonPath('cash_out.earned_points_7d', 1000)->assertJsonPath('cash_out.high_earning', false);
    }

    public function test_refunds_do_not_count_as_earning(): void
    {
        $this->payout($this->user);
        $this->history($this->user, 50, 'earned', '2026-11-29 12:00:00');
        $this->history($this->user, 5000, 'refund', '2026-11-29 12:00:00');
        // Existing admin edits are tagged earned with this description, not an adjustment enum.
        $this->history($this->user, 6000, 'earned', '2026-11-29 12:00:00', 'Admin adjustment by Review Admin');
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/admin/cash-outs')->assertOk()
            ->assertJsonPath('cash_outs.data.0.earned_points_7d', 50)
            ->assertJsonPath('cash_outs.data.0.high_earning', false);
        $this->assertSame(700, (int) $this->user->fresh()->total_points);
    }

    public function test_needs_check_list_is_admin_only(): void
    {
        $this->getJson('/api/admin/session-items?status=needs_check')->assertUnauthorized();
        Sanctum::actingAs($this->user);
        $this->getJson('/api/admin/session-items?status=needs_check')->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/admin/session-items?status=needs_check')->assertOk()->assertJsonCount(0, 'items.data');
    }

    public function test_needs_check_list_has_review_evidence_and_pagination_without_secrets(): void
    {
        $machine = RvmMachine::create(['name' => 'Review Kiosk', 'machine_code' => 'REVIEW-7', 'status' => 'active']);
        $session = RecyclingSession::create(['user_id' => $this->user->id, 'machine_id' => $machine->id,
            'session_code' => 'REVIEW7', 'status' => 'active', 'started_at' => now()]);
        $base = ['session_id' => $session->id, 'user_id' => $this->user->id, 'machine_id' => $machine->id,
            'status' => SessionItem::NEEDS_CHECK, 'material' => 'plastic', 'deposit_reserved_at' => now()->subMinute()];
        $first = SessionItem::create($base + ['deposit_job_id' => 'job-7', 'image_path' => 'private/capture.jpg']);
        $second = SessionItem::create($base);
        SessionItem::create(array_replace($base, ['status' => SessionItem::CREDITED]));
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/admin/session-items?status=needs_check&per_page=1')->assertOk()
            ->assertJsonPath('items.total', 2)->assertJsonPath('items.last_page', 2)
            ->assertJsonPath('items.data.0.id', $first->id)
            ->assertJsonPath('items.data.0.machine.name', 'Review Kiosk')
            ->assertJsonPath('items.data.0.machine.machine_code', 'REVIEW-7')
            ->assertJsonPath('items.data.0.user.name', 'Review User')
            ->assertJsonPath('items.data.0.session_id', $session->id)
            ->assertJsonPath('items.data.0.material', 'plastic')
            ->assertJsonPath('items.data.0.deposit_job_id', 'job-7')
            ->assertJsonPath('items.data.0.deposit_reserved_at', now()->subMinute()->utc()->toISOString())
            ->assertJsonStructure(['items' => ['data' => [['created_at', 'updated_at', 'dropped_at', 'credited_at']]]])
            ->assertJsonMissingPath('items.data.0.image_path')
            ->assertJsonMissingPath('items.data.0.user.email')
            ->assertJsonMissingPath('items.data.0.machine.api_key_hash');
        $this->getJson('/api/admin/session-items?status=needs_check&per_page=1&page=2')->assertOk()
            ->assertJsonPath('items.data.0.id', $second->id)->assertJsonPath('items.data.0.deposit_job_id', null);
        $this->getJson('/api/admin/session-items?status=credited')->assertUnprocessable();
        $this->getJson('/api/admin/session-items?per_page=10000')->assertUnprocessable();
        $this->assertSame(SessionItem::NEEDS_CHECK, $first->fresh()->status);
        $this->assertSame(700, (int) $this->user->fresh()->total_points);
    }
}
