<?php

namespace Tests\Feature\Security;

use App\Models\QrSession;
use App\Models\RvmMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Laravel\Sanctum\TransientToken;
use Tests\TestCase;

// #6: a password changes only through the dedicated endpoint with the current password,
// and never through a kiosk grant (someone standing at the machine after the owner left).
class CredentialChangeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::create(['name' => 'Owner', 'email' => 'owner@test.local', 'role' => 'user',
            'password_hash' => Hash::make('old-password'), 'is_verified' => 1, 'total_points' => 0]);
    }

    private function passwordStillOld(): bool
    {
        return Hash::check('old-password', $this->user->fresh()->password_hash);
    }

    public function test_new_password_must_differ_from_current(): void
    {
        Sanctum::actingAs($this->user, ['*']);
        $this->putJson('/api/user/password', ['current_password' => 'old-password', 'new_password' => 'old-password',
            'new_password_confirmation' => 'old-password'])->assertStatus(422)->assertJsonPath('code', 'password_same_as_current');
        $this->assertTrue($this->passwordStillOld());
    }

    public function test_me_reports_has_password_without_hash(): void
    {
        Sanctum::actingAs($this->user, ['*']);
        $response = $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.has_password', true);
        $this->assertArrayNotHasKey('password_hash', $response->json('user'));
        $this->user->update(['password_hash' => null, 'google_id' => 'test-google-id']);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.has_password', false);
    }

    public function test_profile_update_ignores_password(): void
    {
        Sanctum::actingAs($this->user, ['*']);

        $this->putJson('/api/user/profile', ['name' => 'Renamed',
            'password' => 'hijacked-1', 'password_confirmation' => 'hijacked-1'])->assertOk();

        $this->assertSame('Renamed', $this->user->fresh()->name);
        $this->assertTrue($this->passwordStillOld());
    }

    public function test_password_change_requires_current_password(): void
    {
        Sanctum::actingAs($this->user, ['*']);

        $this->putJson('/api/user/password', ['current_password' => 'wrong',
            'new_password' => 'new-password', 'new_password_confirmation' => 'new-password'])->assertStatus(422);
        $this->assertTrue($this->passwordStillOld());

        // One minimum length everywhere: 8, as at registration.
        $this->putJson('/api/user/password', ['current_password' => 'old-password',
            'new_password' => 'short7x', 'new_password_confirmation' => 'short7x'])->assertStatus(422);

        $this->putJson('/api/user/password', ['current_password' => 'old-password',
            'new_password' => 'new-password', 'new_password_confirmation' => 'new-password'])->assertOk();
        $this->assertTrue(Hash::check('new-password', $this->user->fresh()->password_hash));
    }

    public function test_kiosk_token_cannot_change_password_even_with_bearer(): void
    {
        $machine = RvmMachine::create(['machine_code' => 'RVM-CRED', 'name' => 'Cred machine',
            'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'CRED01', 'kiosk_token' => 'kiosk-cred',
            'status' => 'scanned', 'scanned_by' => $this->user->id, 'expires_at' => Carbon::now()->addMinutes(20)]);
        $bearer = $this->user->createToken('phone')->plainTextToken;

        $this->withHeaders(['X-Kiosk-Token' => 'kiosk-cred', 'Authorization' => "Bearer {$bearer}"])
            ->putJson('/api/user/password', ['current_password' => 'old-password',
                'new_password' => 'new-password', 'new_password_confirmation' => 'new-password'])
            ->assertStatus(403);

        $this->assertTrue($this->passwordStillOld());
    }

    public function test_password_change_signs_out_other_devices(): void
    {
        $phone = $this->user->createToken('phone')->plainTextToken;
        $this->user->createToken('laptop');
        $this->user->createToken('ipad');

        $this->withHeader('Authorization', "Bearer {$phone}")->putJson('/api/user/password', ['current_password' => 'old-password',
            'new_password' => 'new-password', 'new_password_confirmation' => 'new-password'])->assertOk();

        $this->assertSame(['phone'], $this->user->tokens()->pluck('name')->all());
    }

    public function test_logout_all_devices_revokes_every_token(): void
    {
        $phone = $this->user->createToken('phone')->plainTextToken;
        $this->user->createToken('laptop');

        $this->withHeader('Authorization', "Bearer {$phone}")->postJson('/api/auth/logout-all')->assertOk();

        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_kiosk_token_cannot_log_out_all_devices(): void
    {
        $machine = RvmMachine::create(['machine_code' => 'RVM-ALL', 'name' => 'All machine',
            'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'ALL01', 'kiosk_token' => 'kiosk-all',
            'status' => 'scanned', 'scanned_by' => $this->user->id, 'expires_at' => Carbon::now()->addMinutes(20)]);
        $this->user->createToken('phone');

        $this->withHeaders(['X-Kiosk-Token' => 'kiosk-all'])->postJson('/api/auth/logout-all')->assertStatus(403);

        $this->assertSame(1, $this->user->tokens()->count());
    }

    public function test_password_change_without_a_stored_token_revokes_every_token(): void
    {
        $this->user->createToken('phone');
        $this->user->createToken('laptop');
        $this->actingAs($this->user->withAccessToken(new TransientToken), 'sanctum');

        $this->putJson('/api/user/password', ['current_password' => 'old-password',
            'new_password' => 'new-password', 'new_password_confirmation' => 'new-password'])->assertOk();

        $this->assertTrue(Hash::check('new-password', $this->user->fresh()->password_hash));
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_mixed_bearer_and_kiosk_headers_cannot_log_out_all_devices(): void
    {
        $machine = RvmMachine::create(['machine_code' => 'RVM-MIX', 'name' => 'Mix machine',
            'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'MIX01', 'kiosk_token' => 'kiosk-mix',
            'status' => 'scanned', 'scanned_by' => $this->user->id, 'expires_at' => Carbon::now()->addMinutes(20)]);
        $phone = $this->user->createToken('phone')->plainTextToken;

        $this->withHeaders(['Authorization' => "Bearer {$phone}", 'X-Kiosk-Token' => 'kiosk-mix'])
            ->postJson('/api/auth/logout-all')->assertStatus(403);

        $this->assertSame(1, $this->user->tokens()->count());
    }
}
