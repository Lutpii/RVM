<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

// #7: Google sign-in links only the same Google subject; an email that already belongs to another
// account is never adopted (no email is proven today: there is no email OTP and emails may be made up).
class GoogleLinkPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function fakeGoogle(string $id, string $email, string $name = 'Google Name'): void
    {
        $googleUser = (new SocialiteUser())->map([
            'id' => $id, 'name' => $name, 'email' => $email, 'avatar' => 'https://example.com/a.png',
        ]);
        $provider = Mockery::mock();
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('setHttpClient')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    private function hitCallback()
    {
        Cache::put('oauth_state:test-state', ['nonce' => 'test-nonce', 'frontend' => 'https://rvm.test'], now()->addMinutes(10));

        return $this->withCookie('oauth_nonce', 'test-nonce')->get('/auth/google/callback?state=test-state&code=google-code');
    }

    public function test_same_google_subject_logs_in(): void
    {
        User::create(['name' => 'Linked', 'email' => 'linked@example.com', 'google_id' => 'g-1',
            'role' => 'user', 'is_verified' => 1, 'total_points' => 10]);
        $this->fakeGoogle('g-1', 'linked@example.com');

        $this->hitCallback()->assertRedirectContains('https://rvm.test/#/auth/callback?code=');
        $this->assertSame(1, User::count());
    }

    public function test_email_collision_is_refused_and_keeps_existing_sessions_untouched(): void
    {
        $existing = User::create(['name' => 'Email account', 'email' => 'taken@example.com',
            'password_hash' => bcrypt('password'), 'role' => 'user', 'is_verified' => 1, 'total_points' => 750]);
        $existing->createToken('old-session');
        $this->fakeGoogle('g-attacker', 'taken@example.com');

        $this->hitCallback()->assertRedirect('https://rvm.test/#/login?error=google_email_in_use');

        $existing->refresh();
        $this->assertNull($existing->google_id);
        $this->assertSame(1, $existing->tokens()->count());
        $this->assertSame(1, User::count());
    }

    public function test_google_id_is_never_replaced(): void
    {
        User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'google_id' => 'g-owner',
            'role' => 'user', 'is_verified' => 1, 'total_points' => 0]);
        $this->fakeGoogle('g-other', 'owner@example.com');

        $this->hitCallback()->assertRedirect('https://rvm.test/#/login?error=google_email_in_use');
        $this->assertSame('g-owner', User::where('email', 'owner@example.com')->value('google_id'));
    }

    public function test_email_change_to_another_accounts_email_keeps_the_old_email(): void
    {
        User::create(['name' => 'Linked', 'email' => 'mine@example.com', 'google_id' => 'g-2',
            'role' => 'user', 'is_verified' => 1, 'total_points' => 0]);
        User::create(['name' => 'Other', 'email' => 'other@example.com', 'password_hash' => bcrypt('x'),
            'role' => 'user', 'is_verified' => 1, 'total_points' => 0]);
        $this->fakeGoogle('g-2', 'other@example.com');

        $this->hitCallback()->assertRedirectContains('/#/auth/callback?code=');
        $this->assertSame('mine@example.com', User::where('google_id', 'g-2')->value('email'));
    }

    public function test_concurrent_first_google_login_creates_one_account(): void
    {
        // A parallel callback inserts the same Google account between our lookup and our insert.
        User::creating(function (User $u) {
            if ($u->google_id === 'g-race' && !\DB::table('users')->where('google_id', 'g-race')->exists()) {
                \DB::table('users')->insert(['name' => 'Winner', 'email' => 'race@example.com', 'google_id' => 'g-race',
                    'role' => 'user', 'is_verified' => 1, 'total_points' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->fakeGoogle('g-race', 'race@example.com');

        $this->hitCallback()->assertRedirectContains('/#/auth/callback?code=');
        $this->assertSame(1, User::where('google_id', 'g-race')->count());
    }
}
