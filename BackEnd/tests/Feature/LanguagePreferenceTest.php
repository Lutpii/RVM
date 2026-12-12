<?php
namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\{User, RvmMachine, QrSession};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Hash, Mail};
use Laravel\Socialite\Facades\Socialite;
use Tests\TestCase;

class LanguagePreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_language_creation_auth_profile_matrix(): void
    {
        Mail::fake();
        config(['services.otp_enabled' => false]);
        foreach (['en', 'my', 'id', 'zh-Hans', 'ta', null] as $i => $language) {
            $input = ['name' => 'Language', 'email' => "language{$i}@test.local", 'password' => 'password123', 'password_confirmation' => 'password123'];
            if ($language !== null) $input['initial_language'] = $language;
            $res = $this->postJson('/api/auth/register', $input)->assertCreated()->assertJsonPath('user.preferred_language', $language ?? 'en');
            $this->assertSame($language ?? 'en', User::where('email', $input['email'])->value('preferred_language'));
            $token = $res->json('token');
            auth()->forgetGuards();
            $this->withToken($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.preferred_language', $language ?? 'en');
            $this->getJson('/api/user/profile')->assertOk()->assertJsonPath('user.preferred_language', $language ?? 'en');
            foreach (['en', 'my', 'id', 'zh-Hans', 'ta'] as $choice) {
                $this->putJson('/api/user/profile', ['preferred_language' => $choice])->assertOk()->assertJsonPath('user.preferred_language', $choice);
            }
            $this->putJson('/api/user/profile', ['preferred_language' => 'xx'])->assertUnprocessable();
            $this->assertSame('ta', User::where('email', $input['email'])->value('preferred_language'));
        }
        $this->postJson('/api/auth/register', ['name' => 'Bad', 'email' => 'bad@test.local', 'password' => 'password123', 'password_confirmation' => 'password123', 'initial_language' => 'xx'])->assertUnprocessable();
        $this->assertFalse(User::where('email', 'bad@test.local')->exists());

        config(['services.otp_enabled' => true]);
        $this->postJson('/api/auth/register', ['name' => 'Pending', 'email' => 'pending@test.local', 'password' => 'password123', 'password_confirmation' => 'password123', 'initial_language' => 'my'])->assertCreated()->assertJsonMissingPath('token');
        $pending = User::where('email', 'pending@test.local')->firstOrFail();
        $this->assertSame('my', $pending->preferred_language);
        $this->postJson('/api/auth/register', ['name' => 'Pending', 'email' => 'pending@test.local', 'password' => 'password123', 'password_confirmation' => 'password123', 'initial_language' => 'ta'])->assertCreated();
        $this->assertSame('my', $pending->fresh()->preferred_language);

        $u = User::create(['name' => 'Old', 'email' => 'old@test.local', 'password_hash' => Hash::make('password123'), 'role' => 'user', 'is_verified' => 1]);
        $this->withHeader('X-App-Locale', 'my')->postJson('/api/auth/login', ['email' => $u->email, 'password' => 'wrong'])->assertUnauthorized();
        $this->assertNull($u->fresh()->preferred_language);
        $this->postJson('/api/auth/login', ['email' => $u->email, 'password' => 'password123'])->assertOk()->assertJsonPath('user.preferred_language', 'my');
        $this->withHeader('X-App-Locale', 'ta')->postJson('/api/auth/login', ['email' => $u->email, 'password' => 'password123'])->assertOk()->assertJsonPath('user.preferred_language', 'my');

        $u->update(['preferred_language' => null, 'is_verified' => 0, 'otp_code' => '123456', 'otp_expires_at' => now()->addMinutes(5)]);
        $this->postJson('/api/auth/verify-otp', ['email' => $u->email, 'otp' => '000000'])->assertStatus(400);
        $this->assertNull($u->fresh()->preferred_language);
        $this->postJson('/api/auth/verify-otp', ['email' => $u->email, 'otp' => '123456'])->assertOk()->assertJsonPath('user.preferred_language', 'ta');

        // A stale null snapshot must reread the locked row, including a competing winner.
        $u->update(['preferred_language' => null]);
        $stale = $u->fresh();
        $u->update(['preferred_language' => 'id']);
        $method = new \ReflectionMethod(AuthController::class, 'initializeLanguage');
        $method->setAccessible(true);
        $method->invoke(app(AuthController::class), $stale, 'my');
        $this->assertSame('id', $stale->preferred_language);
        $this->assertSame('id', $u->fresh()->preferred_language);

        auth()->forgetGuards();
        $this->withHeader('Authorization', '')->withHeader('X-Kiosk-Token', 'language-kiosk');
        $machine = RvmMachine::create(['machine_code' => 'LANG-KIOSK', 'name' => 'Kiosk', 'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'language-qr', 'kiosk_token' => 'language-kiosk', 'status' => 'scanned', 'scanned_by' => $u->id, 'expires_at' => now()->addMinutes(5)]);
        foreach (['en' => 'Profile changes are only available from your own account, not a shared kiosk.',
            'my' => 'Perubahan profil hanya tersedia daripada akaun anda sendiri, bukan kiosk berkongsi.',
            'id' => 'Perubahan profil hanya tersedia dari akun Anda sendiri, bukan kios bersama.'] as $language => $message) {
            $this->withHeader('X-App-Locale', $language)->putJson('/api/user/profile', ['preferred_language' => 'my'])
                ->assertForbidden()->assertJsonPath('message', $message);
        }
        $this->assertSame('id', $u->fresh()->preferred_language);
    }

    public function test_google_language_comes_from_nonce_state_and_saved_choice_wins(): void
    {
        $google = new \Laravel\Socialite\Two\User();
        $google->map(['id' => 'language-google', 'name' => 'Google', 'email' => 'google-language@test.local', 'avatar' => null]);
        $driver = \Mockery::mock();
        $driver->shouldReceive('stateless','redirectUrl','setHttpClient')->andReturnSelf();
        $driver->shouldReceive('user')->andReturn($google);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
        foreach (['my', 'ta'] as $i => $language) {
            Cache::put("oauth_state:language-state{$i}", ['nonce' => 'language-nonce', 'frontend' => 'http://localhost', 'language' => $language, 'client_ticket' => 'opaque-tab-ticket'], 600);
            $res = $this->withCookie('oauth_nonce', 'language-nonce')->get("/auth/google/callback?state=language-state{$i}")->assertRedirect();
            $target = $res->headers->get('Location');
            parse_str(parse_url($target, PHP_URL_FRAGMENT) ? explode('?', parse_url($target, PHP_URL_FRAGMENT), 2)[1] : '', $query);
            $this->assertSame('opaque-tab-ticket', $query['ticket'] ?? null);
            $this->postJson('/api/auth/google/exchange', ['code' => $query['code'], 'client_ticket' => 'opaque-tab-ticket'])->assertOk()->assertJsonPath('user.preferred_language', 'my');
        }
        $u = User::where('google_id', 'language-google')->firstOrFail();
        $this->assertSame('my', $u->preferred_language);
    }

    public function test_google_exchange_refuses_missing_or_mismatched_tab_ticket(): void
    {
        foreach ([null, 'other-tab-ticket'] as $ticket) {
            Cache::put('oauth_code:ticket-bound', ['token' => 'must-not-leak', 'user' => ['id' => 1], 'client_ticket' => 'original-tab-ticket'], 60);
            $body = ['code' => 'ticket-bound'];
            if ($ticket) $body['client_ticket'] = $ticket;
            $this->postJson('/api/auth/google/exchange', $body)->assertStatus(400)->assertJsonMissingPath('token');
        }
    }

    public function test_google_exchange_projects_a_newer_saved_language(): void
    {
        $user = User::create(['name' => 'Google', 'email' => 'newer-language@test.local', 'role' => 'user', 'is_verified' => 1, 'preferred_language' => 'my']);
        Cache::put('oauth_code:newer-language', ['token' => 'one-time', 'user' => ['id' => $user->id, 'preferred_language' => 'my']], 60);
        $user->update(['preferred_language' => 'id']);
        $this->postJson('/api/auth/google/exchange', ['code' => 'newer-language'])->assertOk()->assertJsonPath('user.preferred_language', 'id');
    }
}
