<?php
namespace Tests\Feature;

use App\Models\AdminLog;
use App\Models\PointsHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminUpdateUserTest extends TestCase
{
    use RefreshDatabase;

    private function actors(): array
    {
        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin@test.local', 'phone' => '0123456789',
            'password_hash' => bcrypt('password'), 'role' => 'admin', 'is_verified' => 1, 'total_points' => 0,
        ]);
        $user = User::create([
            'name' => 'Old', 'email' => 'u@test.local', 'phone' => '0111111111',
            'password_hash' => bcrypt('password'), 'role' => 'user', 'is_verified' => 1, 'total_points' => 100,
        ]);
        Sanctum::actingAs($admin, ['*']);
        return [$admin, $user];
    }

    public function test_legacy_balance_fields_rejected(): void
    {
        [, $user] = $this->actors();
        foreach ([['total_points' => 150], ['total_points' => 100], ['demo_total_points' => 0],
            ['total_points' => null], ['total_points' => 150, 'name' => 'Changed'],
            ['role' => 'admin', 'demo_total_points' => 10]] as $payload) {
            $this->putJson("/api/admin/users/{$user->id}", $payload)->assertUnprocessable()
                ->assertJsonPath('code', 'legacy_balance_fields_not_supported');
        }
        $this->assertSame(100, (int) $user->fresh()->total_points);
        $this->assertSame('Old', $user->fresh()->name);
        $this->assertSame('user', $user->fresh()->effectiveRole());
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseCount('admin_logs', 0);
    }

    public function test_update_without_points_change_writes_no_ledger_row(): void
    {
        [, $user] = $this->actors();
        $before = PointsHistory::count();

        $payload = ['name' => 'New'];
        $this->putJson("/api/admin/users/{$user->id}", $payload)->assertOk();

        $this->assertSame('New', $user->fresh()->name);
        $this->assertSame($before, PointsHistory::count());
    }

    public function test_invalid_payload_rejected(): void
    {
        [, $user] = $this->actors();
        $this->putJson("/api/admin/users/{$user->id}", ['total_points' => -5])->assertStatus(422);
        $this->putJson("/api/admin/users/{$user->id}", ['role' => 'superadmin'])->assertStatus(422);
        $this->putJson("/api/admin/users/{$user->id}", ['email' => 'not-an-email'])->assertStatus(422);
    }
}
