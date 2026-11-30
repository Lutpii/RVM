<?php

namespace Tests\Feature\Security;

use App\Models\QrSession;
use App\Models\RvmMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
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
}
