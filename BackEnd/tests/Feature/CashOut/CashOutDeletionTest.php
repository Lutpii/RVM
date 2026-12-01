<?php

namespace Tests\Feature\CashOut;

use App\Http\Controllers\UserController;
use App\Http\Controllers\AdminController;
use App\Models\RewardRedemption;
use App\Models\QrSession;
use App\Models\RvmMachine;
use App\Models\User;
use App\Services\CashOut\CashOutService;
use App\Services\CashOut\CashOutSettings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CashOutDeletionTest extends TestCase
{
    use DatabaseMigrations, MakesRedemptions;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        config(['services.telegram.bot_token' => null, 'services.telegram.admin_chat_id' => null]);
    }

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
    }

    private function user(string $role = 'user'): User
    {
        return User::create(['name' => 'Snapshot User', 'email' => Str::uuid() . '@test.local', 'role' => $role, 'is_verified' => 1, 'total_points' => 500]);
    }

    private function row(User $user, string $status): RewardRedemption
    {
        return $this->realRedemption(['user_id' => $user->id, 'reward_name' => 'Cash Redemption', 'points_spent' => 500,
            'ewallet_provider' => 'GrabPay', 'ewallet_account' => '60123456789', 'payout_status' => $status,
            'payout_method' => 'manual', 'destination_type' => 'ewallet', 'amount_sen' => 500, 'provenance' => 'live',
            'user_name_snapshot' => $user->name, 'user_email_snapshot' => $user->email]);
    }

    public function test_delete_refused_while_active(): void
    {
        $user = $this->user();
        Sanctum::actingAs($user, ['*']);
        $r = $this->row($user, 'pending');
        foreach (['pending', 'processing'] as $status) {
            $r->update(['payout_status' => $status]);
            $this->deleteJson('/api/user/account')->assertUnprocessable()->assertJsonPath('code', 'active_exists');
            $this->assertDatabaseHas('users', ['id' => $user->id]);
        }
    }

    public function test_delete_allowed_after_paid_and_row_survives_with_snapshot(): void
    {
        $user = $this->user();
        $r = $this->row($user, 'paid');
        Sanctum::actingAs($user, ['*']);
        $this->deleteJson('/api/user/account')->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertNull($r->fresh()->user_id);
        $this->assertSame('Snapshot User', $r->fresh()->user_name_snapshot);
        $this->assertSame($user->email, $r->fresh()->user_email_snapshot);
    }

    public function test_delete_takes_user_lock(): void
    {
        $user = $this->user();
        $request = Request::create('/api/user/account', 'DELETE');
        $request->setUserResolver(fn () => $user);
        $this->withBlockedUser($user, fn () => app(UserController::class)->deleteAccount($request));
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_admin_delete_cannot_bypass_active_guard(): void
    {
        $user = $this->user();
        $this->row($user, 'processing');
        Sanctum::actingAs($this->user('admin'), ['*']);
        $this->deleteJson('/api/admin/users/' . $user->id)->assertUnprocessable()->assertJsonPath('code', 'active_exists');
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('admin_logs', ['action' => 'delete_user', 'target_id' => $user->id]);
    }

    public function test_admin_delete_also_takes_user_lock(): void
    {
        $user = $this->user();
        $admin = $this->user('admin');
        $request = Request::create('/api/admin/users/' . $user->id, 'DELETE');
        $request->setUserResolver(fn () => $admin);
        $this->withBlockedUser($user, fn () => app(AdminController::class)->deleteUser($request, $user->id));
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseCount('admin_logs', 0);
    }

    public function test_refund_takes_user_lock_before_redemption_lock(): void
    {
        $user = $this->user();
        $admin = $this->user('admin');
        $r = $this->row($user, 'pending');
        $this->withBlockedUser($user, fn () => app(CashOutService::class)->reject($r, $admin, (string) Str::uuid(), 'not_registered', null));
        $this->assertSame(500, (int) $user->fresh()->total_points);
        $this->assertSame('pending', $r->fresh()->payout_status);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_kiosk_token_cannot_delete_the_scanned_users_account(): void
    {
        $user = $this->user();
        $machine = RvmMachine::create(['machine_code' => 'DELETE-KIOSK', 'name' => 'Kiosk', 'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'delete-qr', 'kiosk_token' => 'delete-kiosk',
            'status' => 'scanned', 'scanned_by' => $user->id, 'expires_at' => now()->addMinutes(5)]);
        $this->withHeader('X-Kiosk-Token', 'delete-kiosk')->deleteJson('/api/user/account')->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    /** X41: an admin's claim must never be stranded by losing the account or admin access. */
    private function claimedBy(User $admin): RewardRedemption
    {
        $r = $this->row($this->user(), 'pending');
        app(CashOutService::class)->claim($r, $admin, (string) Str::uuid());

        return $r->fresh();
    }

    public function test_claimant_cannot_delete_own_account_while_holding_claim(): void
    {
        $admin = $this->user('admin');
        $r = $this->claimedBy($admin);
        Sanctum::actingAs($admin, ['*']);
        $this->deleteJson('/api/user/account')->assertUnprocessable()->assertJsonPath('code', 'holds_claims');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertSame($admin->id, (int) $r->fresh()->claimed_by);
    }

    public function test_admin_cannot_delete_another_admin_holding_claim(): void
    {
        $claimant = $this->user('admin');
        $this->claimedBy($claimant);
        Sanctum::actingAs($this->user('admin'), ['*']);
        $this->deleteJson('/api/admin/users/' . $claimant->id)->assertUnprocessable()->assertJsonPath('code', 'holds_claims');
        $this->assertDatabaseHas('users', ['id' => $claimant->id]);
        $this->assertDatabaseMissing('admin_logs', ['action' => 'delete_user', 'target_id' => $claimant->id]);
    }

    public function test_claimant_cannot_be_demoted_or_suspended_while_holding_claim(): void
    {
        $claimant = $this->user('admin');
        $this->claimedBy($claimant);
        Sanctum::actingAs($this->user('admin'), ['*']);
        foreach ([[['role' => 'user'], 'held_claims'], [['account_status' => 'suspended'], 'holds_claims']] as [$change, $code]) {
            $this->putJson('/api/admin/users/' . $claimant->id, $change)->assertUnprocessable()->assertJsonPath('code', $code);
        }
        $fresh = $claimant->fresh();
        $this->assertSame('admin', $fresh->role);
        $this->assertSame('active', $fresh->account_status);
        // Other edits of the claimant are still allowed.
        $this->putJson('/api/admin/users/' . $claimant->id, ['name' => 'Renamed'])->assertOk();
    }

    public function test_claimant_can_be_deleted_after_settling(): void
    {
        $claimant = $this->user('admin');
        $r = $this->claimedBy($claimant);
        app(CashOutService::class)->markPaid($r, $claimant, (string) Str::uuid(), $r->claim_token, 'REF-1');
        Sanctum::actingAs($this->user('admin'), ['*']);
        $this->deleteJson('/api/admin/users/' . $claimant->id)->assertOk();
        $this->assertSame('paid', $r->fresh()->payout_status);
    }

    public function test_admin_action_takes_actor_lock_before_redemption_lock(): void
    {
        $admin = $this->user('admin');
        $r = $this->row($this->user(), 'pending');
        $this->withBlockedUser($admin, fn () => app(CashOutService::class)->claim($r, $admin, (string) Str::uuid()));
        $this->assertSame('pending', $r->fresh()->payout_status);
    }

    public function test_admin_action_rechecks_role_and_status_from_locked_row(): void
    {
        foreach ([['role' => 'user'], ['account_status' => 'suspended']] as $change) {
            $admin = $this->user('admin');
            $r = $this->row($this->user(), 'pending');
            User::whereKey($admin->id)->update($change);
            try {
                // $admin is the stale in-memory model that still says admin/active.
                app(CashOutService::class)->claim($r, $admin, (string) Str::uuid());
                $this->fail('A demoted or suspended admin must not claim.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            $this->assertSame('pending', $r->fresh()->payout_status);
        }
    }

    // X79: the delete audit insert's FK locks the acting admin's row, so admin delete must lock the actor
    // together with the target (ascending id, like admin cash-out actions) before anything else.
    public function test_admin_delete_takes_actor_lock_up_front(): void
    {
        $admin = $this->user('admin');
        $target = $this->user();
        $request = Request::create('/api/admin/users/' . $target->id, 'DELETE');
        $request->setUserResolver(fn () => $admin);
        $this->withBlockedUser($admin, fn () => app(AdminController::class)->deleteUser($request, $target->id));
        $this->assertDatabaseHas('users', ['id' => $target->id]);
        $this->assertDatabaseCount('admin_logs', 0);
    }

    // X66: the audit insert's FK locks the admin's user row, so a settings save must take that user lock
    // before touching app_settings (create() locks user, then settings).
    public function test_settings_save_takes_admin_user_lock_before_settings(): void
    {
        $admin = $this->user('admin');
        config(['database.connections.cash_out_blocker' => config('database.connections.mysql')]);
        $blocker = DB::connection('cash_out_blocker');
        $timeout = (int) DB::selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS seconds')->seconds;
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $blocker->beginTransaction();
        $blocker->table('users')->where('id', $admin->id)->lockForUpdate()->first();
        $settingsWrittenFirst = false;
        DB::listen(function ($query) use (&$settingsWrittenFirst) {
            $sql = strtolower($query->sql);
            if ($query->connectionName === 'mysql' && str_contains($sql, 'app_settings')
                && (str_contains($sql, 'for update') || str_starts_with($sql, 'insert') || str_starts_with($sql, 'update'))) {
                $settingsWrittenFirst = true;
            }
        });
        $timedOut = null;
        try {
            app(CashOutSettings::class)->save(['points_per_unit' => 100, 'rm_per_unit' => 1, 'min_points' => 500], $admin);
        } catch (QueryException $e) {
            $timedOut = $e;
        } finally {
            $blocker->rollBack();
            DB::disconnect('cash_out_blocker');
            DB::statement('SET SESSION innodb_lock_wait_timeout = ' . $timeout);
        }
        $this->assertNotNull($timedOut, 'The save must wait for the admin user row.');
        $this->assertSame(1205, (int) $timedOut->errorInfo[1]);
        $this->assertStringContainsString('users', $timedOut->getSql());
        $this->assertFalse($settingsWrittenFirst, 'app_settings must not be locked or written before the admin user row.');
    }

    private function withBlockedUser(User $user, callable $action): void
    {
        config(['database.connections.cash_out_blocker' => config('database.connections.mysql')]);
        $blocker = DB::connection('cash_out_blocker');
        $timeout = (int) DB::selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS seconds')->seconds;
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $blocker->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $blocker->beginTransaction();
        $blocker->table('users')->where('id', $user->id)->lockForUpdate()->first();
        $redemptionLockedFirst = false;
        DB::listen(function ($query) use (&$redemptionLockedFirst) {
            if ($query->connectionName === 'mysql' && str_contains(strtolower($query->sql), 'for update')
                && str_contains($query->sql, 'reward_redemptions')) {
                $redemptionLockedFirst = true;
            }
        });
        $locked = false;
        try {
            $action();
        } catch (QueryException $e) {
            $this->assertSame(1205, (int) $e->errorInfo[1]);
            $this->assertStringContainsString('for update', strtolower($e->getSql()));
            $this->assertStringContainsString('users', $e->getSql());
            $locked = true;
        } finally {
            $blocker->rollBack();
            DB::disconnect('cash_out_blocker');
            DB::statement('SET SESSION innodb_lock_wait_timeout = ' . $timeout);
        }
        $this->assertTrue($locked, 'Mutation must wait for the independent connection holding the user row.');
        $this->assertFalse($redemptionLockedFirst, 'The redemption must not be locked before the blocked user row.');
    }
}
