<?php

namespace Tests\Feature\CashOut;

use App\Models\AppSetting;
use App\Models\RewardRedemption;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

abstract class SimulatedCashOutTestCase extends TestCase
{
    use RefreshDatabase, MakesRedemptions;

    protected User $owner;
    protected User $admin;

    protected function beforeRefreshingDatabase(): void
    {
        // Runs before migrate:fresh: never refresh a database outside rvm_db_test_*.
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        Mail::fake();
        config(['services.telegram.bot_token' => 'test-token', 'services.telegram.admin_chat_id' => 'test-chat', 'mail.default' => 'smtp']);
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'Asia/Kuala_Lumpur'));
        AppSetting::updateOrCreate(['key' => 'cash_out'], ['version' => 1, 'value' => [
            'points_per_unit' => 100, 'rm_per_unit' => 1.00, 'min_points' => 500,
            'daily_max_sen' => 1000, 'payout_method' => 'manual', 'confirmed' => true,
        ]]);
        $this->flag(true);
        $this->owner = User::create(['name' => 'Demo owner', 'email' => 'demo@test.local', 'role' => 'user', 'is_verified' => 1, 'total_points' => 7000]);
        $this->owner->forceFill(['account_role' => 'demo', 'demo_total_points' => 2000])->save();
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'role' => 'admin', 'is_verified' => 1]);
        Sanctum::actingAs($this->owner, ['*']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function flag(bool $enabled, array $ids = []): void
    {
        AppSetting::updateOrCreate(['key' => 'demo_role'], ['version' => 1,
            'value' => ['enabled' => $enabled, 'allow_user_ids' => $ids, 'ticks_enabled' => false]]);
    }

    protected function input(array $extra = []): array
    {
        return array_replace(['operation_id' => (string) Str::uuid(), 'settings_version' => 1, 'points' => 500,
            'destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '0123456789', 'save' => true], $extra);
    }

    protected function row(?bool $demo = true, array $extra = []): RewardRedemption
    {
        $r = new RewardRedemption(array_replace(['user_id' => $this->owner->id, 'reward_name' => 'Cash Redemption',
            'points_spent' => 500, 'amount_sen' => 500, 'cash_amount_rm' => '5.00', 'destination_type' => 'ewallet',
            'ewallet_provider' => 'GrabPay', 'ewallet_account' => '60123456789', 'payout_status' => 'pending',
            'payout_method' => $demo === true ? 'simulated' : 'manual', 'provenance' => 'live'], $extra));
        $r->forceFill(['is_demo' => $demo])->save();
        return $r;
    }

    protected function annotate($row, string $class): void
    {
        DB::table('demo_data_annotations')->insert(['entity_type' => $row->getTable(), 'entity_id' => $row->id,
            'classification' => $class, 'revision' => 1, 'reason' => 'Test origin evidence', 'actor_id' => $this->admin->id, 'created_at' => now()]);
    }
}
