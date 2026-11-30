<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\FonnteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

// #8 + #12: an OTP that was never delivered must not verify an account, and the public resend
// endpoint must not reveal whether an email/phone is registered.
class OtpDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.otp_enabled' => true]);
        RateLimiter::clear('otp-send:known@test.local');
        RateLimiter::clear('otp-send:nobody@test.local');
    }

    private function register(array $extra): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/auth/register', $extra + [
            'name' => 'New User', 'password' => 'password123', 'password_confirmation' => 'password123',
        ]);
    }

    public function test_delivery_failure_leaves_account_unverified_without_token(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('mailer down'));

        $res = $this->register(['email' => 'fail@test.local']);

        $res->assertStatus(503)->assertJsonPath('success', false)->assertJsonPath('code', 'otp_delivery_failed')
            ->assertJsonMissingPath('token');
        $user = User::where('email', 'fail@test.local')->first();
        $this->assertSame(0, (int) $user->is_verified);
        $this->assertNull($user->otp_code, 'an undelivered code must not stay usable');
    }

    public function test_fonnte_false_counts_as_failure(): void
    {
        $this->mock(FonnteService::class)->shouldReceive('send')->andReturn(false);

        $res = $this->register(['phone' => '60123456789']);

        $res->assertStatus(503)->assertJsonPath('code', 'otp_delivery_failed')->assertJsonMissingPath('token');
        $this->assertSame(0, (int) User::where('phone', '60123456789')->value('is_verified'));
    }

    public function test_disabled_otp_keeps_the_explicit_auto_verify_policy(): void
    {
        config(['services.otp_enabled' => false]);

        $res = $this->register(['email' => 'policy@test.local']);

        $res->assertStatus(201)->assertJsonStructure(['token']);
        $this->assertSame(1, (int) User::where('email', 'policy@test.local')->value('is_verified'));
    }

    public function test_successful_delivery_still_requires_the_code(): void
    {
        Mail::fake();

        $this->register(['email' => 'ok@test.local'])->assertStatus(201)->assertJsonMissingPath('token');
        $this->assertSame(0, (int) User::where('email', 'ok@test.local')->value('is_verified'));
    }

    public function test_resend_response_identical_for_unknown_account(): void
    {
        Mail::fake();
        User::create(['name' => 'Known', 'email' => 'known@test.local', 'password_hash' => bcrypt('x'),
            'role' => 'user', 'is_verified' => 0, 'total_points' => 0]);

        $known = $this->postJson('/api/auth/send-otp', ['email' => 'known@test.local']);
        $unknown = $this->postJson('/api/auth/send-otp', ['email' => 'nobody@test.local']);

        $this->assertSame($known->status(), $unknown->status());
        $this->assertSame($known->json(), $unknown->json());
    }

    public function test_resend_failure_returns_the_same_public_response_and_invalidates_the_code(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('mailer down'));
        $user = User::create(['name' => 'Known', 'email' => 'known@test.local', 'password_hash' => bcrypt('x'),
            'role' => 'user', 'is_verified' => 0, 'total_points' => 0]);

        $failed = $this->postJson('/api/auth/send-otp', ['email' => 'known@test.local']);
        $unknown = $this->postJson('/api/auth/send-otp', ['email' => 'nobody@test.local']);

        $this->assertSame($unknown->json(), $failed->json());
        $this->assertNull($user->fresh()->otp_code);
    }

    public function test_resend_throttle_counts_unknown_accounts(): void
    {
        foreach (range(1, 3) as $i) {
            $this->postJson('/api/auth/send-otp', ['email' => 'nobody@test.local'])->assertOk();
        }
        $this->postJson('/api/auth/send-otp', ['email' => 'nobody@test.local'])->assertStatus(429);
    }
}
