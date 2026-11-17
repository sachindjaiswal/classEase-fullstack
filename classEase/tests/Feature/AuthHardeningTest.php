<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| Phase 3D — Authentication Hardening
|--------------------------------------------------------------------------
|
| Test-first suite for login/register rate limiting and Sanctum token
| expiration. Rate-limiter state lives in the array cache store (forced
| via phpunit.xml CACHE_STORE), which honors Carbon fake time — so the
| "resets after the window" case is tested deterministically via
| travel() with no real delays.
|
| Tests 1–5 and 7 are written to FAIL against the unprotected
| implementation (no throttle middleware, expiration = null) and pass
| after the hardening lands. Tests 6, 8 and 9 are control tests that
| must pass both before and after.
|
*/

beforeEach(function () {
    // Rate limiter counters live in the limiter cache store; flush it so
    // tests never observe each other's attempt counts.
    Cache::store(config('cache.limiter'))->flush();
});

function hardeningUser(string $email): User
{
    // The Pest.php global beforeEach binds TenantContext to the default
    // 'test-school' institution, so the model hook stamps the account
    // into a valid tenant automatically — no explicit tenant_id needed.
    return User::create([
        'name' => 'Hardening Test User',
        'email' => $email,
        'password' => 'secret123',
        'role' => 'student',
    ]);
}

function registerPayload(string $email, string $name = 'Reg User'): array
{
    return [
        'name' => $name,
        'email' => $email,
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'tenant_slug' => 'test-school',
    ];
}

test('sixth login attempt for one account is throttled', function () {
    $email = 'acct-throttle@hardening.test';
    hardeningUser($email);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/login', [
            'email' => $email,
            'password' => 'wrong-password',
        ])->assertStatus(422);
    }

    // Even a VALID password is now refused: the limiter fires before the
    // auth check, so the sixth attempt cannot be a credential guess.
    $this->postJson('/api/login', [
        'email' => $email,
        'password' => 'secret123',
    ])->assertStatus(429);
});

test('account-based login limit applies across different ip addresses', function () {
    $email = 'cross-ip@hardening.test';
    hardeningUser($email);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10']);
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/login', [
            'email' => $email,
            'password' => 'wrong-password',
        ])->assertStatus(422);
    }

    // A brand new IP must not bypass the account-based limit.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20']);
    $this->postJson('/api/login', [
        'email' => $email,
        'password' => 'secret123',
    ])->assertStatus(429);
});

test('ip-based login limit applies across different email addresses', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.30']);

    // 30 distinct emails: every request misses the account limit
    // (one hit each) and is only counted by the IP limit.
    for ($i = 0; $i < 30; $i++) {
        $this->postJson('/api/login', [
            'email' => "ip-limit-{$i}@hardening.test",
            'password' => 'wrong-password',
        ])->assertStatus(422);
    }

    $this->postJson('/api/login', [
        'email' => 'ip-limit-30@hardening.test',
        'password' => 'wrong-password',
    ])->assertStatus(429);
});

test('login throttling resets after the configured window', function () {
    $email = 'window-reset@hardening.test';
    hardeningUser($email);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/login', [
            'email' => $email,
            'password' => 'wrong-password',
        ])->assertStatus(422);
    }
    $this->postJson('/api/login', [
        'email' => $email,
        'password' => 'secret123',
    ])->assertStatus(429);

    // Advance 61 seconds past the 60-second window — deterministic
    // because the array cache store honors Carbon fake time.
    $this->travel(61)->seconds();

    $this->postJson('/api/login', [
        'email' => $email,
        'password' => 'secret123',
    ])->assertStatus(200);

    $this->travelBack();
});

test('fourth registration attempt from the same ip is throttled', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.40']);

    for ($i = 0; $i < 3; $i++) {
        $this->postJson('/api/register', registerPayload("register-throttle-{$i}@hardening.test"))
            ->assertCreated();
    }

    $this->postJson('/api/register', registerPayload('register-throttle-4@hardening.test'))
        ->assertStatus(429);
});

test('registration from another ip has an independent limit', function () {

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50']);
    for ($i = 0; $i < 3; $i++) {
        $this->postJson('/api/register', registerPayload("register-other-ip-{$i}@hardening.test"))
            ->assertCreated();
    }

    // The other IP's first attempt must succeed: limits are per-IP.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.60']);
    $this->postJson('/api/register', registerPayload('register-other-ip-3@hardening.test'))
        ->assertCreated();
});

test('a token older than seven days is rejected with 401', function () {
    $user = hardeningUser('expired-token@hardening.test');
    $token = $user->createToken('hardening-test')->plainTextToken;

    // Global expiration is 7 days = 10080 minutes; go one minute past
    // the boundary to avoid edge-equality ambiguity.
    $this->travel((60 * 24 * 7) + 1)->minutes();

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->getJson('/api/me')
        ->assertStatus(401);

    $this->travelBack();
});

test('a fresh token remains valid', function () {
    $user = hardeningUser('fresh-token@hardening.test');
    $token = $user->createToken('hardening-test')->plainTextToken;

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->getJson('/api/me')
        ->assertStatus(200)
        ->assertJsonPath('user.email', 'fresh-token@hardening.test');
});

test('logout continues revoking only the current token', function () {
    $user = hardeningUser('logout-only@hardening.test');
    $first = $user->createToken('first')->plainTextToken;
    $second = $user->createToken('second')->plainTextToken;

    $this->withHeaders(['Authorization' => "Bearer {$first}"])
        ->postJson('/api/logout')
        ->assertOk();

    // The RequestGuard singleton caches its resolved user for the whole
    // test process (framework behavior; real HTTP is unaffected), so each
    // subsequent auth-sensitive request must drop the cached guards to
    // force genuine token re-validation.
    auth()->forgetGuards();
    $this->withHeaders(['Authorization' => "Bearer {$first}"])
        ->getJson('/api/me')
        ->assertStatus(401);

    auth()->forgetGuards();
    $this->withHeaders(['Authorization' => "Bearer {$second}"])
        ->getJson('/api/me')
        ->assertStatus(200);
});
