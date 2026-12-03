<?php

namespace Tests\Feature;

use Database\Factories\UserFactory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocalFixtureSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
        $this->assertContains(DB::connection()->getDatabaseName(), [
            'rvm_db_test_demo_codex', 'rvm_db_test_demo_claude',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_factory_create_login_actual_columns(): void
    {
        $attributes = UserFactory::new()->raw();
        $this->assertArrayHasKey('password_hash', $attributes);
        $this->assertArrayNotHasKey('email_verified_at', $attributes);
        $user = UserFactory::new()->create();

        $this->assertSame(1, (int) $user->is_verified);
        $this->assertTrue(Hash::check('password', $user->password_hash));
        $this->assertArrayNotHasKey('password', $user->getAttributes());
        $this->assertArrayNotHasKey('email_verified_at', $user->getAttributes());
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('success', true)->assertJsonStructure(['token']);
    }

    public function test_factory_unverified_state(): void
    {
        $attributes = UserFactory::new()->unverified()->raw();
        $this->assertArrayHasKey('is_verified', $attributes);
        $this->assertArrayNotHasKey('email_verified_at', $attributes);
        $user = UserFactory::new()->unverified()->create();

        $this->assertSame(0, (int) $user->is_verified);
        $this->assertArrayNotHasKey('email_verified_at', $user->getAttributes());
    }

    public function test_seeder_login_and_example_test_emails(): void
    {
        $this->seed(DatabaseSeeder::class);
        $users = DB::table('users')->orderBy('email')->get();
        $this->assertSame([
            'admin@example.test', 'demo@example.test', 'user1@example.test', 'user2@example.test',
        ], $users->pluck('email')->all());
        foreach ($users as $user) {
            $this->assertNull($user->phone);
            $this->assertNull($user->google_id);
            $this->assertNull($user->otp_code);
            $this->assertNull($user->remember_token);
            $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
                ->assertOk()->assertJsonPath('success', true);
        }
        $this->assertSame(['DSME', 'FKOM', 'FTKEE'], DB::table('locations')->orderBy('name')->pluck('name')->all());
        $this->assertDatabaseCount('rvm_machines', 4);
        $this->assertSame(3, DB::table('rvm_machines')->where('is_demo', false)->count());
        $this->assertSame(1, DB::table('rvm_machines')->where('is_demo', true)->count());
        $this->assertDatabaseCount('reward_items', 2);
        $this->assertDatabaseCount('transactions', 2);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertDatabaseCount('demo_points_history', 1);
        $this->assertSame(10, (int) DB::table('users')->where('email', 'user1@example.test')->value('total_points'));
        $this->assertSame(0, (int) DB::table('users')->where('email', 'demo@example.test')->value('total_points'));
        $this->assertSame(10, (int) DB::table('users')->where('email', 'demo@example.test')->value('demo_total_points'));
        $this->assertDatabaseCount('user_payout_accounts', 0);
        $this->assertDatabaseCount('reward_redemptions', 0);
    }

    public function test_seeder_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('users', 4);
        $snapshot = $this->fixtureRows();
        $this->seed(DatabaseSeeder::class);
        $this->assertSame($snapshot, $this->fixtureRows());
    }

    private function fixtureRows(): array
    {
        $rows = [];
        foreach (['users', 'locations', 'rvm_machines', 'reward_items', 'recycling_sessions',
            'transactions', 'points_history', 'demo_points_history'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        return $rows;
    }
}
