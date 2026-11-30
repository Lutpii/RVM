<?php

namespace Tests\Feature\Security;

use App\Models\QrSession;
use App\Models\RvmMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// #11: suspending a user kills their scanned kiosk grants, so reinstating the account cannot revive them.
class SuspensionRevokesGrantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reinstated_user_old_kiosk_grant_stays_dead(): void
    {
        $member = User::create(['name' => 'Member', 'email' => 'm@test.local', 'role' => 'user',
            'is_verified' => 1, 'total_points' => 0, 'account_status' => 'active']);
        $admin = User::create(['name' => 'Admin', 'email' => 'a@test.local', 'role' => 'admin',
            'is_verified' => 1, 'total_points' => 0, 'account_status' => 'active']);
        $machine = RvmMachine::create(['machine_code' => 'RVM-GRANT', 'name' => 'Grant machine',
            'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'GRANT1', 'kiosk_token' => 'kiosk-grant-token',
            'status' => 'scanned', 'scanned_by' => $member->id, 'expires_at' => Carbon::now()->addMinutes(20)]);

        // The grant works before the suspension.
        $this->withHeader('X-Kiosk-Token', 'kiosk-grant-token')->getJson('/api/auth/me')->assertOk();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        Sanctum::actingAs($admin, ['*']);
        $this->putJson("/api/admin/users/{$member->id}", ['account_status' => 'suspended'])->assertOk();
        $this->putJson("/api/admin/users/{$member->id}", ['account_status' => 'active'])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['X-Kiosk-Token' => 'kiosk-grant-token', 'Authorization' => ''])
            ->getJson('/api/auth/me')->assertUnauthorized();
        $this->assertSame('expired', QrSession::where('qr_token', 'GRANT1')->value('status'));
    }
}
