<?php

namespace App\Http\Controllers;

use App\Mail\OtpMail;
use App\Models\User;
use App\Services\FonnteService;
use Illuminate\Http\Request;
use App\Support\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Socialite\Facades\Socialite;
use Carbon\Carbon;

class AuthController extends Controller
{
    protected FonnteService $fonnte;

    public function __construct(FonnteService $fonnte)
    {
        $this->fonnte = $fonnte;
    }

    // Register with email/password
    public function register(Request $request): JsonResponse
    {
        $input = $request->only(['name', 'email', 'phone', 'password', 'password_confirmation', 'initial_language']);
        // 'unique' only fires against an already-*verified* row — a previous
        // registration that never finished OTP (closed the tab, refresh, etc.)
        // has no other way back in otherwise: there's nothing to log into yet
        // (no verified account) and re-submitting the same form would
        // otherwise be permanently rejected as "already taken". Falling
        // through instead re-sends a fresh OTP to that same unverified row —
        // idempotent register, no client-side "resume" state to go stale.
        $validator = Validator::make($input, [
            'name'     => 'required|string|max:100',
            'email'    => ['required_without:phone', 'email', Rule::unique('users', 'email')->where(fn ($q) => $q->where('is_verified', 1))],
            'phone'    => ['required_without:email', 'string', 'max:20', Rule::unique('users', 'phone')->where(fn ($q) => $q->where('is_verified', 1))],
            'password' => 'required|string|min:8|confirmed',
            'initial_language' => 'sometimes|in:en,my,id,zh-Hans,ta',
        ]);

        if ($validator->fails()) {
            if ($request->filled('email') && is_string($request->email)) {
                $registered = User::where('email', $request->email)->where('is_verified', 1)->first();
                if ($registered) return $this->registeredEmailResponse($registered);
            }
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $existing = $request->email
            ? User::where('email', $request->email)->first()
            : User::where('phone', $request->phone)->first();

        if ($existing) {
            if ($existing->is_verified) return $this->registeredEmailResponse($existing);
            // Same cap as the dedicated resend endpoint (sendOtp() below) —
            // otherwise this path has no rate limit at all and becomes a free
            // way to spam OTPs at someone else's still-unverified email/phone.
            $identifier = $request->email ?: $request->phone;
            $sendKey = 'otp-send:' . $identifier;
            if (RateLimiter::tooManyAttempts($sendKey, 3)) {
                $seconds = RateLimiter::availableIn($sendKey);
                return response()->json(['success' => false, 'message' => __('messages.too_many_otp_requests', ['seconds' => $seconds])], 429);
            }
            RateLimiter::hit($sendKey, 600);

            $existing->update([
                'name'          => $input['name'],
                'password_hash' => Hash::make($input['password']),
            ]);
            $user = $existing;
        } else {
            $user = User::create([
                'name'          => $input['name'],
                'email'         => $input['email'] ?? null,
                'phone'         => $input['phone'] ?? null,
                'password_hash' => Hash::make($input['password']),
                'is_verified'   => 0,
                'role'          => 'user',
                'total_points'  => 0,
                'preferred_language' => $input['initial_language'] ?? 'en',
            ]);
        }

        // Send OTP — via WhatsApp if a phone was given, otherwise via email (at
        // least one of the two is always present per the validation above).
        $otpResult = $this->generateAndSendOtp($user);

        // OTP_ENABLED=false is the deployment's explicit policy (no mailer can reach real users):
        // verify and sign in straight away. A real delivery failure is NOT that policy: the account
        // stays unverified, no token, and the user can retry (register again or resend).
        if ($otpResult === 'disabled') {
            $user->update(['is_verified' => 1, 'otp_code' => null, 'otp_expires_at' => null]);
            $token = $this->issueLoginToken($user);

            return response()->json([
                'success' => true,
                'message' => __('messages.register_success_otp_sent'),
                'token'   => $token,
                'user'    => $this->formatUser($user),
            ], 201);
        }
        if ($otpResult === 'failed') {
            return response()->json([
                'success' => false,
                'code'    => 'otp_delivery_failed',
                'message' => __('messages.otp_delivery_failed'),
            ], 503);
        }

        // No token here on purpose — OTP verification is mandatory before an
        // account is usable at all. verifyOtp() is the only place a fresh
        // registration gets a session (see also login()'s is_verified gate,
        // which enforces the same rule for someone re-attempting to log in
        // before verifying).
        return response()->json([
            'success' => true,
            'message' => __('messages.register_success_otp_sent'),
        ], 201);
    }

    private function registeredEmailResponse(User $user): JsonResponse
    {
        $message = __('messages.email_already_registered');
        return response()->json(['success' => false, 'code' => 'email_already_registered', 'message' => $message,
            'errors' => ['email' => [$message]], 'sign_in_method' => $user->google_id ? 'google' : 'password'], 422);
    }

    // Login with email/password
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email'    => 'required_without:phone|email',
            'phone'    => 'required_without:email|string',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        // Per-account lockout, independent of the generic per-IP API throttle —
        // otherwise a distributed attacker (rotating IPs) has no real limit on
        // password guesses against one account.
        $throttleKey = 'login:' . Str::lower($request->email ?? $request->phone);
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            SecurityLog::auth('login_locked', null, $request->email ?? $request->phone, $request);
            return response()->json(['success' => false, 'message' => __('messages.too_many_login_attempts', ['seconds' => $seconds])], 429);
        }

        $user = $request->email
            ? User::where('email', $request->email)->first()
            : User::where('phone', $request->phone)->first();

        if (!$user || !Hash::check($request->password, $user->password_hash)) {
            RateLimiter::hit($throttleKey, 60);
            SecurityLog::auth('login_failed', null, $request->email ?? $request->phone, $request);
            return response()->json(['success' => false, 'message' => __('messages.invalid_credentials')], 401);
        }

        RateLimiter::clear($throttleKey);

        // Checked only after the password, so the account's state is never
        // revealed to someone who doesn't know it (A08).
        if ($user->account_status === 'suspended') {
            SecurityLog::auth('login_suspended', $user, null, $request);
            return $this->suspendedResponse();
        }

        // OTP verification is mandatory — a correct password on an unverified
        // account proves it's really them, but doesn't grant a session. Resend
        // a fresh OTP (same cap as sendOtp()'s own resend endpoint) so they can
        // finish verifying right from the login screen instead of getting stuck.
        if (!$user->is_verified && !config('services.otp_enabled')) {
            $user->update(['is_verified' => 1, 'otp_code' => null, 'otp_expires_at' => null]);
        }

        if (!$user->is_verified) {
            $identifier = $user->email ?: $user->phone;
            $sendKey = 'otp-send:' . $identifier;
            if (!RateLimiter::tooManyAttempts($sendKey, 3)) {
                RateLimiter::hit($sendKey, 600);
                $this->generateAndSendOtp($user);
            }

            return response()->json([
                'success'            => false,
                'needs_verification' => true,
                'message'            => __('messages.account_not_verified'),
            ], 403);
        }

        $token = $this->issueLoginToken($user);
        SecurityLog::auth('login_success', $user, null, $request);

        return response()->json([
            'success' => true,
            'message' => __('messages.login_success'),
            'token'   => $token,
            'user'    => $this->formatUser($user),
        ]);
    }

    // Resend OTP — via WhatsApp (Fonnte) if the account has a phone, otherwise
    // via email. Accepts whichever identifier the account was registered with.
    public function sendOtp(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required_without:email|string',
            'email' => 'required_without:phone|email',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        // Cap how often OTPs can be requested for one account — otherwise anyone
        // can spam a victim's WhatsApp/inbox (cost + annoyance) with unlimited sends.
        $identifier = $request->phone ?: $request->email;
        $sendKey = 'otp-send:' . $identifier;
        if (RateLimiter::tooManyAttempts($sendKey, 3)) {
            $seconds = RateLimiter::availableIn($sendKey);
            return response()->json(['success' => false, 'message' => __('messages.too_many_otp_requests', ['seconds' => $seconds])], 429);
        }

        // #12: the same throttle hit and the same public answer whether the account exists, the
        // send works or it fails, so this endpoint cannot be used to find registered emails/phones.
        RateLimiter::hit($sendKey, 600);
        $user = $request->phone
            ? User::where('phone', $request->phone)->first()
            : User::where('email', $request->email)->first();
        if ($user) {
            $this->generateAndSendOtp($user);
        }

        return response()->json(['success' => true, 'message' => __('messages.otp_sent')]);
    }

    // Verify OTP — same dual phone/email identifier as sendOtp() above.
    public function verifyOtp(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required_without:email|string',
            'email' => 'required_without:phone|email',
            'otp'   => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        // Per-account lockout on the 6-digit code — the 5-minute validity window
        // alone is not enough protection against a distributed brute force.
        $identifier = $request->phone ?: $request->email;
        $verifyKey = 'otp-verify:' . $identifier;
        if (RateLimiter::tooManyAttempts($verifyKey, 5)) {
            $seconds = RateLimiter::availableIn($verifyKey);
            return response()->json(['success' => false, 'message' => __('messages.too_many_otp_attempts', ['seconds' => $seconds])], 429);
        }

        $user = $request->phone
            ? User::where('phone', $request->phone)->first()
            : User::where('email', $request->email)->first();

        // hash_equals() for constant-time comparison — otp_code is never null-safe
        // here (cast to string) since hash_equals() rejects a null needle/haystack.
        if (!$user || !hash_equals((string) $user->otp_code, (string) $request->otp)) {
            RateLimiter::hit($verifyKey, 300);
            return response()->json(['success' => false, 'message' => __('messages.invalid_otp')], 400);
        }

        if (Carbon::now()->isAfter($user->otp_expires_at)) {
            return response()->json(['success' => false, 'message' => __('messages.otp_expired')], 400);
        }

        RateLimiter::clear($verifyKey);
        $user->update(['is_verified' => 1, 'otp_code' => null, 'otp_expires_at' => null]);

        if ($user->account_status === 'suspended') {
            return $this->suspendedResponse();
        }

        $token = $this->issueLoginToken($user);

        return response()->json([
            'success' => true,
            'message' => __('messages.account_verified'),
            'token'   => $token,
            'user'    => $this->formatUser($user),
        ]);
    }

    // Step 1/2: called via the frontend's proxied axios client. The Vite dev
    // proxy rewrites the Host header to its own backend target, so
    // $request->root() here would reflect that internal target (127.0.0.1),
    // not an address the caller can actually reach — wrong for anyone not on
    // the same machine, e.g. a phone on the same hotspot as a LAN-IP-hosted
    // frontend. The frontend passes its own window.location.hostname, which
    // it always knows correctly regardless of the proxy; this server's own
    // real port (config, not inferred) is combined with it. Falls back to
    // $request->root() when no host is given (e.g. direct/non-proxied calls).
    public function googleRedirect(Request $request): JsonResponse
    {
        $root = $this->resolveBackendRoot($request, $request->query('host'));

        // Carried through to googleStart() as a query param (a fresh top-level
        // navigation to a different host — nothing here survives except what's
        // in the URL) so googleCallback() can send the browser back to
        // whichever device/IP actually started the login, instead of a single
        // hardcoded FRONTEND_URL that breaks the moment testing moves from
        // localhost to a phone on the hotspot (or the hotspot's IP changes).
        $frontend = $this->sanitizeFrontendOrigin($request->query('frontend'));
        $params = ['language' => $this->validLanguage($request->header('X-App-Locale'))];
        if ($frontend) $params['frontend'] = $frontend;
        if (is_string($request->query('client_ticket')) && preg_match('/^[a-zA-Z0-9-]{16,100}$/', $request->query('client_ticket'))) {
            $params['client_ticket'] = $request->query('client_ticket');
        }
        $url = $root . '/auth/google/start?' . http_build_query($params);

        return response()->json(['success' => true, 'url' => $url]);
    }

    // Only a private-network/localhost origin is ever honored — this value
    // ends up as an unauthenticated redirect target carrying a live OAuth
    // exchange code, so accepting an arbitrary caller-supplied origin here
    // would be an open redirect that hands a real login code to any site an
    // attacker names. Local dev/LAN testing never needs anything outside
    // this range; a real public deployment sets FRONTEND_URL and never
    // reaches this at all (the frontend only sends this param over http/https
    // to begin with, both covered below).
    private function sanitizeFrontendOrigin(?string $origin): ?string
    {
        if (!$origin) {
            return null;
        }
        $pattern = '#^https?://(localhost|127\.0\.0\.1|10\.\d{1,3}\.\d{1,3}\.\d{1,3}|172\.(1[6-9]|2\d|3[01])\.\d{1,3}\.\d{1,3}|192\.168\.\d{1,3}\.\d{1,3})(:\d{1,5})?$#i';
        return preg_match($pattern, $origin) ? $origin : null;
    }

    // Single source of truth for "what address can the caller use to reach
    // this backend directly" — shared by googleRedirect(), googleStart(), and
    // googleCallback() so all three agree on the same host.
    //
    // Priority:
    // 1. PUBLIC_BACKEND_URL (e.g. an ngrok tunnel) — required whenever the
    //    caller is a phone on a private IP: Google's OAuth flatly rejects a
    //    redirect_uri on a private/LAN address ("device_id and device_name
    //    are required for private IP"), so nothing inferred from the request
    //    can ever satisfy Google in that case — only a real public HTTPS
    //    tunnel does.
    // 2. $host (a hostname the frontend told us, e.g. window.location.hostname
    //    when called through the Vite proxy) + this server's own configured
    //    port — for a direct LAN IP with no tunnel (works for anything except
    //    Google login itself, per the above).
    // 3. $request->root() — plain localhost, single machine, nothing proxied.
    private function resolveBackendRoot(Request $request, ?string $host = null): string
    {
        if ($publicUrl = config('services.public_backend_url')) {
            return rtrim($publicUrl, '/');
        }
        if ($host) {
            // php artisan serve only ever serves plain HTTP, regardless of
            // whether the (proxied) frontend is HTTPS.
            return 'http://' . $host . ':' . config('services.backend_port');
        }
        return $request->root();
    }

    // Step 2/2: reached via a real top-level browser navigation straight to
    // this server's own host (see googleRedirect() above and loginWithGoogle()
    // in the frontend) — NOT through the frontend dev server's proxy. That
    // matters because Google's own redirect back to googleCallback() also
    // lands directly on this same real host, and the nonce cookie set here
    // must be readable there. Setting it via the proxied call instead (the
    // previous version of this fix) scoped the cookie to the frontend's
    // apparent host, which Google's callback never shares — the cookie
    // silently never arrived and every login failed with google_auth_failed.
    public function googleStart(Request $request): RedirectResponse
    {
        // Socialite's own stateless() skips its session-backed state check (this
        // is a pure JSON API with no session middleware on /api), so state/nonce
        // are reimplemented here by hand: state travels with Google's redirect,
        // nonce travels in an httpOnly cookie on this same browser. The callback
        // only proceeds if both come back and match — a request replayed or
        // forged from a different browser won't have the matching cookie.
        $state = Str::random(40);
        $nonce = Str::random(40);
        // frontend already validated in googleRedirect() — re-checked here too
        // since this URL is otherwise just as guessable as any other GET route.
        $frontend = $this->sanitizeFrontendOrigin($request->query('frontend'))
            ?? config('services.frontend_url');
        $clientTicket = $request->query('client_ticket');
        $clientTicket = is_string($clientTicket) && preg_match('/^[a-zA-Z0-9-]{16,100}$/', $clientTicket) ? $clientTicket : null;
        Cache::put("oauth_state:{$state}", ['nonce' => $nonce, 'frontend' => $frontend,
            'language' => $this->validLanguage($request->query('language')), 'client_ticket' => $clientTicket], now()->addMinutes(10));

        // Must match what googleCallback() below computes, or the token
        // exchange rejects it as a mismatch. Whatever this resolves to must
        // still be pre-registered as an authorized redirect URI in the
        // Google Cloud Console project.
        $redirectUri = $this->resolveBackendRoot($request) . '/auth/google/callback';
        // Without 'prompt' => 'select_account', Google silently reuses whichever
        // account is already active in the browser instead of asking — fine with
        // one Google session, confusing/wrong the moment someone has more than one.
        $url = Socialite::driver('google')->stateless()->with(['state' => $state, 'prompt' => 'select_account'])->redirectUrl($redirectUri)->redirect()->getTargetUrl();

        // Secure flag follows the actual request scheme — local dev runs plain
        // HTTP (php artisan serve), where a Secure cookie would silently never
        // be stored at all.
        return redirect($url)
            ->cookie('oauth_nonce', $nonce, 10, '/', null, $request->isSecure(), true, false, 'Lax');
    }

    // Google OAuth callback — verifies state/nonce, then hands the frontend a
    // short-lived single-use exchange code instead of the real bearer token, so
    // the token itself never sits in a URL (browser history, server access logs,
    // a shared/bookmarked link) even briefly.
    public function googleCallback(Request $request): RedirectResponse
    {
        $state       = $request->query('state');
        $stored      = $state ? Cache::pull("oauth_state:{$state}") : null;
        // $stored is null whenever the state already expired/was consumed —
        // config('services.frontend_url') is the only place left to send the
        // error redirect in that case, since there's nothing else to read it from.
        $frontendUrl   = rtrim($stored['frontend'] ?? config('services.frontend_url'), '/');
        $expectedNonce = $stored['nonce'] ?? null;
        $cookieNonce   = $request->cookie('oauth_nonce');

        if (!$state || !$expectedNonce || !$cookieNonce || !hash_equals($expectedNonce, $cookieNonce)) {
            Log::warning('[GoogleAuth] nonce check failed', [
                'has_state' => (bool) $state, 'has_expected' => (bool) $expectedNonce,
                'has_cookie' => (bool) $cookieNonce,
                'match' => ($expectedNonce && $cookieNonce) ? hash_equals($expectedNonce, $cookieNonce) : null,
            ]);
            return redirect("{$frontendUrl}/#/login?error=google_auth_failed")->withoutCookie('oauth_nonce');
        }

        try {
            // Must match the redirectUrl googleStart() sent to Google exactly.
            $redirectUri = $this->resolveBackendRoot($request) . '/auth/google/callback';

            // This machine's HTTP_PROXY/HTTPS_PROXY env vars point at a dead
            // local proxy (127.0.0.1:9) on at least some local dev setups —
            // Guzzle honors those by default, which breaks the outbound
            // token-exchange/userinfo calls below with "Failed to connect to
            // 127.0.0.1 port 9". This app has no legitimate reason to proxy
            // its own calls to Google, so disable it here regardless of
            // whatever the host environment happens to have set.
            $googleUser = Socialite::driver('google')->stateless()->redirectUrl($redirectUri)
                ->setHttpClient(new \GuzzleHttp\Client(['proxy' => false]))
                ->user();

            // #7 (30 Nov): only the SAME Google subject signs in to an existing account. An email that
            // already belongs to another account is never adopted: no email is proven today (no email
            // OTP, emails may be made up), so linking by email would hand that account to whoever owns
            // the Google address. That user gets a clear message to sign in the old way instead.
            // 'role' is set only for a brand-new row (see resolveGoogleUser), so admin promotions survive.
            $user = $this->resolveGoogleUser($googleUser);
            if ($user === null) {
                return redirect("{$frontendUrl}/#/login?error=google_email_in_use")->withoutCookie('oauth_nonce');
            }

            if ($user->account_status === 'suspended') {
                return redirect("{$frontendUrl}/#/login?error=account_suspended")->withoutCookie('oauth_nonce');
            }

            $token = $this->issueLoginToken($user, $stored['language'] ?? 'en');
            SecurityLog::auth('google_login', $user, null, $request);

            $code = Str::random(40);
            Cache::put("oauth_code:{$code}", ['token' => $token, 'user' => $this->formatUser($user),
                'client_ticket' => $stored['client_ticket'] ?? null], now()->addSeconds(60));

            $ticketQuery = isset($stored['client_ticket']) ? '&ticket=' . rawurlencode($stored['client_ticket']) : '';
            return redirect("{$frontendUrl}/#/auth/callback?code={$code}{$ticketQuery}")->withoutCookie('oauth_nonce');
        } catch (\Exception $e) {
            Log::warning('[GoogleAuth] exception: ' . $e->getMessage());
            return redirect("{$frontendUrl}/#/login?error=google_auth_failed")->withoutCookie('oauth_nonce');
        }
    }

    /** The account for this Google identity, a new one, or null when the email belongs to another account. */
    private function resolveGoogleUser(\Laravel\Socialite\Contracts\User $googleUser): ?User
    {
        $googleId = (string) $googleUser->getId();
        $email = $googleUser->getEmail();

        $user = User::where('google_id', $googleId)->first();
        if ($user) {
            // 'role' is never touched for an existing row, so admin promotions survive.
            $user->fill(['name' => $googleUser->getName(), 'avatar_url' => $googleUser->getAvatar()]);
            // Follow a changed Google email only when no other account uses it.
            if ($email && $email !== $user->email && !User::where('email', $email)->whereKeyNot($user->id)->exists()) {
                $user->email = $email;
            }
            $user->save();

            return $user;
        }

        if ($email && User::where('email', $email)->exists()) {
            return null;
        }

        $user = new User();
        $user->role = 'user';
        $user->google_id = $googleId;
        $user->fill(['name' => $googleUser->getName(), 'email' => $email,
            'avatar_url' => $googleUser->getAvatar(), 'is_verified' => 1]);
        try {
            $user->save();
        } catch (\Illuminate\Database\QueryException $e) {
            // A parallel first sign-in for the same Google account won the insert: use that row.
            // Anything else (e.g. the email was taken meanwhile) is a refusal, never an adoption.
            return User::where('google_id', $googleId)->first();
        }

        return $user;
    }

    // Redeem the one-time code from googleCallback() for the real token — single
    // use (Cache::pull), short TTL, so even if the code leaked via the redirect
    // URL it's only a live credential for a few seconds and only once.
    public function googleExchange(Request $request): JsonResponse
    {
        $validator = Validator::make($request->only(['code']), ['code' => 'required|string']);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => __('messages.invalid_request')], 422);
        }

        $payload = Cache::pull("oauth_code:{$request->code}");
        if (!$payload) {
            return response()->json(['success' => false, 'message' => __('messages.oauth_code_expired')], 400);
        }
        if (isset($payload['client_ticket']) && (!is_string($request->input('client_ticket'))
            || !hash_equals($payload['client_ticket'], $request->input('client_ticket')))) {
            return response()->json(['success' => false, 'message' => __('messages.oauth_code_expired')], 400);
        }

        // The cached user was formatted during the browser redirect (no platform
        // header), so recompute CO2 for this request; otherwise the card jumps.
        $user = $payload['user'];
        if (isset($user['id']) && ($model = User::find($user['id']))) {
            // A saved preference can change between callback and exchange.
            $user['preferred_language'] = $model->preferred_language;
            if (\App\Support\PlatformRequest::wants($request)) {
                $user['total_carbon_saved'] = app(\App\Services\UserImpactService::class)->carbonFor($model, true);
            }
        }

        return response()->json(['success' => true, 'token' => $payload['token'], 'user' => $user]);
    }

    // Same shape as EnsureAccountActive, so the frontend handles both alike.
    private function suspendedResponse(): JsonResponse
    {
        return response()->json([
            'success'           => false,
            'account_suspended' => true,
            'message'           => __('messages.account_suspended'),
        ], 403);
    }

    // Get current user
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'user' => $this->formatUser($request->user()),
        ]);
    }

    // Logout
    public function logout(Request $request): JsonResponse
    {
        SecurityLog::auth('logout', $request->user(), null, $request);
        $request->user()->currentAccessToken()->delete();
        return response()->json(['success' => true, 'message' => __('messages.logout_success')]);
    }

    // "Sign out of all devices": revokes every token of this account, including this one.
    // A kiosk grant only proves presence at a machine, so it cannot do this.
    public function logoutAll(Request $request): JsonResponse
    {
        if ($request->attributes->get('via_kiosk_token')) {
            return response()->json(['success' => false, 'message' => __('messages.password_change_own_device_only')], 403);
        }
        SecurityLog::auth('logout_all', $request->user(), null, $request);
        $request->user()->tokens()->delete();
        return response()->json(['success' => true, 'message' => __('messages.logout_all_success')]);
    }

    // Refresh token
    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->tokens()->delete();
        $token = $user->createToken('rvm_token')->plainTextToken;
        return response()->json(['success' => true, 'token' => $token]);
    }

    // Private helpers
    // WhatsApp (Fonnte) if the account has a phone — that path was already live
    // and costs nothing extra to keep. Email otherwise, since Resend (already
    // wired up for admin reports) has a free tier and needs no new service.
    // Returns whether the OTP actually went out, so register() can fall back
    // to auto-verifying when the send fails (see the sandbox/unconfigured
    // note at that call site).
    /**
     * Returns 'disabled' (OTP_ENABLED=false: an explicit admin policy, never proof of anything),
     * 'sent', or 'failed' (exception or a provider false return). A failed code is wiped at once so an
     * undelivered OTP can never be used (#8).
     */
    private function generateAndSendOtp(User $user): string
    {
        if (!config('services.otp_enabled')) {
            return 'disabled';
        }

        $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $user->update([
            'otp_code'       => $otp,
            'otp_expires_at' => Carbon::now()->addMinutes(5),
        ]);

        try {
            if ($user->phone) {
                $message = "🌱 *Ultra RVM - Reverse Vending Machine*

Your verification code is:
*{$otp}*

Valid for 5 minutes. Do not share this code.";
                $sent = $this->fonnte->send($user->phone, $message) !== false;
            } else {
                Mail::to($user->email)->send(new OtpMail($otp, $user->name));
                $sent = true;
            }
        } catch (\Throwable $e) {
            Log::warning('OTP send failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            $sent = false;
        }

        if (!$sent) {
            $user->update(['otp_code' => null, 'otp_expires_at' => null]);
            return 'failed';
        }

        return 'sent';
    }

    // A successful sign-in (password, OTP or Google): remember when, then hand
    // out the API token. Token refreshes do not count as a new sign-in.
    private function validLanguage($language): string
    {
        return in_array($language, ['en', 'my', 'id', 'zh-Hans', 'ta'], true) ? $language : 'en';
    }

    private function initializeLanguage(User $user, string $language): void
    {
        // Reread under the row lock: a concurrent login/profile choice always wins
        // over a stale null snapshot. No external calls occur in this retry.
        $saved = DB::transaction(function () use ($user, $language) {
            $current = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($current->preferred_language === null) {
                $current->preferred_language = $this->validLanguage($language);
                $current->save();
            }
            return $current->preferred_language;
        }, 3);
        $user->preferred_language = $saved;
        $user->syncOriginalAttribute('preferred_language');
    }

    private function issueLoginToken(User $user, ?string $language = null): string
    {
        $this->initializeLanguage($user, $language ?? $this->validLanguage(request()->header('X-App-Locale')));
        $user->forceFill(['last_login_at' => now()])->save();
        return $user->createToken('rvm_token')->plainTextToken;
    }

    private function formatUser(User $user): array
    {
        return [
            'id'           => $user->id,
            'name'         => $user->name,
            'email'        => $user->email,
            'phone'        => $user->phone,
            'avatar_url'   => $user->avatar_url,
            'avatar_icon'  => $user->avatar_icon,
            'total_points' => $user->total_points,
            'total_carbon_saved' => app(\App\Services\UserImpactService::class)->carbonFor($user, \App\Support\PlatformRequest::wants()),
            'role'         => $user->effectiveRole(),
            'demo_total_points' => $user->demo_total_points,
            'must_change_password' => (bool) $user->must_change_password,
            'is_verified'  => $user->is_verified,
            'theme_preference' => $user->theme_preference,
            'preferred_language' => $user->preferred_language,
            'created_at'   => $user->created_at,
            // Google-only accounts never had a password set — the frontend
            // uses this to hide the "Change Password" form for them instead
            // of showing a field ("Current Password") they can never fill in.
            'has_password' => !empty($user->password_hash),
        ];
    }

}
