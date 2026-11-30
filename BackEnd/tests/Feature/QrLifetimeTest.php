<?php

namespace Tests\Feature;

use App\Http\Controllers\QrController;
use App\Models\QrSession;
use App\Models\RvmMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class QrLifetimeTest extends TestCase
{
    use RefreshDatabase;

    // Must match QR_LIFETIME_SECONDS in FrontEnd/src/utils/qrToken.js: the kiosk
    // shows each QR for exactly this long before replacing it.
    public function test_a_kiosk_qr_is_valid_for_100_seconds(): void
    {
        Carbon::setTestNow('2026-10-03 10:00:00');
        $machine = RvmMachine::create([
            'machine_code' => 'RVM-QR-' . uniqid(), 'name' => 'QR Machine',
            'location_name' => 'Lobby', 'status' => 'active',
        ]);

        $this->getJson('/api/qr/generate/' . $machine->machine_code)->assertOk();

        $this->assertSame(100, QrController::QR_LIFETIME_SECONDS);
        $qr = QrSession::where('machine_id', $machine->id)->latest('id')->firstOrFail();
        $this->assertEquals(Carbon::parse('2026-10-03 10:01:40'), $qr->expires_at);
        Carbon::setTestNow();
    }

    public function test_expired_qr_status_hides_user_attributes(): void
    {
        // #9: someone who kept the public QR must learn nothing about the scanner once it expired.
        $machine = RvmMachine::create(['machine_code' => 'RVM-QR-EXP', 'name' => 'QR Machine',
            'location_name' => 'Lobby', 'status' => 'active']);
        $user = \App\Models\User::create(['name' => 'Private Name', 'email' => 'p@test.local', 'role' => 'user',
            'is_verified' => 1, 'total_points' => 0, 'theme_preference' => 'dark']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'qr-expired-token', 'kiosk_token' => 'k-expired',
            'status' => 'scanned', 'scanned_by' => $user->id, 'expires_at' => Carbon::now()->subMinute()]);

        $res = $this->getJson('/api/qr/status/qr-expired-token')->assertOk();

        $res->assertJsonPath('status', 'expired');
        $res->assertJsonPath('user_name', null);
        $res->assertJsonPath('theme_preference', null);
    }
}
