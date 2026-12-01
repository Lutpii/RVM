<?php

namespace Tests\Feature\DemoRole;

use App\Models\AdminLog;
use App\Models\AppSetting;
use App\Models\RewardItem;
use App\Models\RewardRedemption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ReadsExcelDownloads;
use Tests\TestCase;

class SimulatedVoucherTest extends TestCase
{
    use RefreshDatabase, ReadsExcelDownloads;

    private User $owner;
    private User $admin;
    private RewardItem $item;

    protected function beforeRefreshingDatabase(): void
    {
        // Runs before migrate:fresh: never refresh a database outside rvm_db_test_*.
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->flag(true);
        $this->owner = $this->user('demo');
        $this->admin = $this->user('admin');
        $this->item = RewardItem::create(['name' => 'Coffee', 'points_cost' => 500, 'stock' => 2, 'is_active' => true]);
        Sanctum::actingAs($this->owner, ['*']);
    }

    private function user(string $role): User
    {
        $user = User::create(['name' => 'Voucher Tester', 'email' => Str::uuid() . '@test.local',
            'role' => 'user', 'is_verified' => 1, 'total_points' => 7000]);
        $user->forceFill(['account_role' => $role, 'demo_total_points' => 1000])->save();
        return $user;
    }

    private function flag(bool $enabled, array $ids = []): void
    {
        AppSetting::updateOrCreate(['key' => 'demo_role'], ['value' => [
            'enabled' => $enabled, 'allow_user_ids' => $ids, 'ticks_enabled' => false]]);
    }

    private function voucher(?bool $demo = true, array $extra = []): RewardRedemption
    {
        $row = new RewardRedemption(array_replace(['user_id' => $this->owner->id, 'reward_item_id' => $this->item->id,
            'reward_name' => 'Coffee', 'points_spent' => 500, 'voucher_code' => 'RVM-' . Str::upper(Str::random(8))], $extra));
        $row->forceFill(['is_demo' => $demo])->save();
        return $row;
    }

    private function publicCheck(string $code, ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        return $this->getJson('/api/vouchers/' . strtolower($code), $token === null ? [] : ['Authorization' => 'Bearer ' . $token]);
    }

    public function test_demo_redeem_debits_demo_and_keeps_stock(): void
    {
        $response = $this->postJson("/api/user/reward-items/{$this->item->id}/redeem", ['is_demo' => false, 'currency' => 'real'])
            ->assertOk()->assertJsonPath('total_points', 0)->assertJsonPath('demo_total_points', 500)
            ->assertJsonPath('redemption.is_demo', true)->assertJsonPath('redemption.fulfillable', false)
            ->assertJsonPath('redemption.status', 'simulated');
        $id = $response->json('redemption.id');
        $this->assertMatchesRegularExpression('/^DEMO-[A-HJ-NP-Z2-9]{6}$/', $response->json('redemption.voucher_code'));
        $this->assertSame(7000, (int) $this->owner->fresh()->total_points);
        $this->assertSame(500, $this->owner->fresh()->demo_total_points);
        $this->assertEquals(2, $this->item->fresh()->stock);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseHas('demo_points_history', ['user_id' => $this->owner->id, 'points_change' => -500,
            'balance_after' => 500, 'event_key' => 'voucher:' . $id, 'source_kind' => 'voucher', 'source_id' => $id]);
    }

    public function test_reward_catalog_classification_is_authoritative_for_demo_and_real(): void
    {
        $this->getJson('/api/user/reward-items?simulated=false')->assertOk()
            ->assertJsonPath('simulated', true)->assertJsonPath('reward_items.0.simulated', true);
        Sanctum::actingAs($this->user('user'), ['*']);
        $this->getJson('/api/user/reward-items?simulated=true')->assertOk()
            ->assertJsonPath('simulated', false)->assertJsonPath('reward_items.0.simulated', false);
    }

    public function test_demo_ignores_stock_but_not_validity(): void
    {
        $this->item->update(['stock' => 0]);
        $this->getJson('/api/user/reward-items')->assertOk()->assertJsonPath('reward_items.0.is_available', true);
        $this->postJson("/api/user/reward-items/{$this->item->id}/redeem")->assertOk();
        foreach ([['valid_from' => now()->addDay()], ['valid_from' => null, 'valid_until' => now()->subDay()],
            ['valid_until' => null, 'is_active' => false]] as $update) {
            $this->item->update($update);
            $this->postJson("/api/user/reward-items/{$this->item->id}/redeem")->assertUnprocessable();
        }
        $this->assertDatabaseCount('reward_redemptions', 1);
        $this->assertEquals(0, $this->item->fresh()->stock);
    }

    public function test_demo_owner_cannot_redeem_real_voucher(): void
    {
        $this->owner->forceFill(['demo_total_points' => 0])->save();
        $this->postJson("/api/user/reward-items/{$this->item->id}/redeem", ['is_demo' => false])
            ->assertUnprocessable()->assertJsonPath('code', 'insufficient_demo_points');
        $this->assertSame(7000, (int) $this->owner->fresh()->total_points);
        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertEquals(2, $this->item->fresh()->stock);
    }

    public function test_public_check_marks_demo_voucher_not_fulfillable(): void
    {
        // Prefix evidence wins over a false persisted marker, including with flag off.
        $row = $this->voucher(false, ['voucher_code' => 'DEMO-ABCDEF']);
        $this->flag(false);
        $this->publicCheck($row->voucher_code)->assertOk()->assertJsonPath('voucher.status', 'simulated')
            ->assertJsonPath('voucher.is_demo', true)->assertJsonPath('voucher.fulfillable', false);
        $row->update(['used_at' => now()]);
        $this->publicCheck($row->voucher_code)->assertOk()->assertJsonPath('voucher.status', 'simulated_used')
            ->assertJsonPath('voucher.fulfillable', false);
    }

    public function test_normal_user_sees_demo_code_as_not_found(): void
    {
        $row = $this->voucher();
        $token = $this->user('user')->createToken('phone')->plainTextToken;
        $hidden = $this->publicCheck($row->voucher_code, $token)->assertNotFound()->json();
        $this->assertSame($hidden, $this->publicCheck('UNKNOWN', $token)->assertNotFound()->json());
    }

    public function test_voucher_check_resolves_optional_bearer(): void
    {
        $demo = $this->voucher();
        $real = $this->voucher(false);
        $this->publicCheck($demo->voucher_code)->assertOk()->assertJsonPath('voucher.status', 'simulated');
        foreach (['user', 'demo', 'admin'] as $role) {
            $token = $this->user($role)->createToken('phone')->plainTextToken;
            $this->publicCheck($real->voucher_code, $token)->assertOk()->assertJsonPath('voucher.status', 'valid');
            $response = $this->publicCheck($demo->voucher_code, $token);
            $role === 'user' ? $response->assertNotFound() : $response->assertOk()->assertJsonPath('voucher.fulfillable', false);
        }
        $this->publicCheck($real->voucher_code, 'invalid-token')->assertUnauthorized();
        $expired = $this->owner->createToken('expired', ['*'], now()->subMinute())->plainTextToken;
        $this->publicCheck($real->voucher_code, $expired)->assertUnauthorized();
        $token = $this->owner->createToken('revoked')->plainTextToken;
        $this->owner->tokens()->delete();
        $this->publicCheck($real->voucher_code, $token)->assertUnauthorized();
    }

    public function test_admin_simulated_use_once_real_fulfilment_refused(): void
    {
        $row = $this->voucher();
        Sanctum::actingAs($this->admin, ['*']);
        $this->postJson("/api/admin/vouchers/{$row->voucher_code}/use?scope=real")
            ->assertConflict()->assertJsonPath('code', 'not_payable');
        $this->assertNull($row->fresh()->used_at);
        $this->flag(false);
        $this->postJson("/api/admin/vouchers/{$row->voucher_code}/use")
            ->assertOk()->assertJsonPath('voucher.status', 'simulated_used')->assertJsonPath('voucher.fulfillable', false);
        $this->postJson("/api/admin/vouchers/{$row->voucher_code}/use?scope=demo")->assertConflict();
        $this->assertEquals($this->admin->id, $row->fresh()->used_by);
        $this->assertSame(1, AdminLog::where('action', 'use_simulated_voucher')->where('target_id', $row->id)->count());
        $this->assertSame(0, AdminLog::where('action', 'use_voucher')->count());
        $this->assertEquals(2, $this->item->fresh()->stock);
    }

    public function test_unresolved_and_quarantined_vouchers_never_fulfil(): void
    {
        $unknown = $this->voucher(null);
        $quarantine = $this->voucher(false);
        DB::table('demo_data_annotations')->insert(['entity_type' => 'reward_redemptions', 'entity_id' => $quarantine->id,
            'classification' => 'quarantine', 'revision' => 1, 'actor_id' => $this->admin->id, 'reason' => 'Unverified', 'created_at' => now()]);
        foreach ([$unknown, $quarantine] as $row) {
            $this->publicCheck($row->voucher_code)->assertOk()->assertJsonPath('voucher.fulfillable', false)
                ->assertJsonPath('voucher.status', 'unavailable');
            Sanctum::actingAs($this->admin, ['*']);
            $this->postJson("/api/admin/vouchers/{$row->voucher_code}/use")->assertConflict()->assertJsonPath('code', 'not_payable');
            $this->assertNull($row->fresh()->used_at);
        }
    }

    public function test_admin_voucher_list_defaults_real(): void
    {
        $real = $this->voucher(false);
        $demo = $this->voucher();
        $this->voucher(null);
        // Current owner role must not reclassify real history.
        Sanctum::actingAs($this->admin, ['*']);
        $this->getJson('/api/admin/redemptions')->assertOk()->assertJsonCount(1, 'redemptions.data')
            ->assertJsonPath('redemptions.data.0.id', $real->id);
        $this->getJson('/api/admin/redemptions?scope=demo')->assertOk()->assertJsonCount(1, 'redemptions.data')
            ->assertJsonPath('redemptions.data.0.id', $demo->id)->assertJsonPath('redemptions.data.0.fulfillable', false);
        $this->getJson('/api/admin/redemptions?scope=all')->assertUnprocessable();
    }

    public function test_voucher_exports_follow_scope_and_keep_simulated_warning(): void
    {
        $real = $this->voucher(false);
        $demo = $this->voucher();
        $this->voucher(null);
        Sanctum::actingAs($this->admin, ['*']);
        $rows = $this->excelTable($this->get('/api/admin/redemptions/export'));
        $this->assertCount(2, $rows);
        $this->assertSame($real->voucher_code, $rows[1][8]);
        $rows = $this->excelTable($this->get('/api/admin/redemptions/export?scope=demo'));
        $this->assertCount(2, $rows);
        $this->assertSame($demo->voucher_code, $rows[1][8]);
        $this->assertContains(trans('messages.voucher_demo_notice'), $rows[1]);
    }

    public function test_history_is_by_currency_and_excludes_cash_outs(): void
    {
        $real = $this->voucher(false);
        $demo = $this->voucher();
        $this->voucher(null);
        $this->voucher(true, ['ewallet_provider' => 'GrabPay']);
        $this->getJson('/api/user/reward-redemptions')->assertOk()->assertJsonCount(1, 'redemptions.data')
            ->assertJsonPath('redemptions.data.0.id', $demo->id)->assertJsonPath('redemptions.data.0.status', 'simulated');
        $this->owner->forceFill(['account_role' => 'user'])->save();
        Sanctum::actingAs($this->owner->fresh(), ['*']);
        $this->getJson('/api/user/reward-redemptions')->assertOk()->assertJsonCount(1, 'redemptions.data')
            ->assertJsonPath('redemptions.data.0.id', $real->id);
    }

    public function test_flag_allowlist_and_pause_block_new_vouchers(): void
    {
        $this->flag(false);
        $this->postJson("/api/user/reward-items/{$this->item->id}/redeem")->assertForbidden()->assertJsonPath('code', 'demo_role_disabled');
        $this->flag(true, [$this->admin->id]);
        $this->postJson("/api/user/reward-items/{$this->item->id}/redeem")->assertForbidden();
        $this->flag(true, [$this->owner->id]);
        AppSetting::updateOrCreate(['key' => 'ops'], ['value' => ['paused' => true]]);
        $this->postJson("/api/user/reward-items/{$this->item->id}/redeem")->assertStatus(503);
        Sanctum::actingAs($this->admin, ['*']);
        $row = $this->voucher();
        $this->postJson("/api/admin/vouchers/{$row->voucher_code}/use?scope=demo")->assertStatus(503);
        $this->assertNull($row->fresh()->used_at);
        $this->assertDatabaseCount('demo_points_history', 0);
    }

    public function test_cash_out_code_cannot_be_used_as_a_voucher(): void
    {
        $row = $this->voucher(false, ['ewallet_provider' => 'GrabPay']);
        $this->publicCheck($row->voucher_code)->assertNotFound();
        Sanctum::actingAs($this->admin, ['*']);
        $this->postJson("/api/admin/vouchers/{$row->voucher_code}/use")->assertNotFound();
        $this->assertNull($row->fresh()->used_at);
    }

    public function test_simulated_voucher_copy_exists_in_all_locales(): void
    {
        foreach (['en', 'my', 'id'] as $locale) {
            foreach (['voucher_demo_notice', 'voucher_demo_used', 'voucher_not_fulfillable', 'voucher_scope', 'voucher_fulfilment',
                'voucher_scope_real', 'voucher_scope_demo', 'voucher_used', 'unauthenticated', 'insufficient_demo_points'] as $key) {
                $copy = trans('messages.' . $key, [], $locale, false);
                $this->assertIsString($copy);
                $this->assertNotSame('messages.' . $key, $copy);
            }
        }
    }
}
