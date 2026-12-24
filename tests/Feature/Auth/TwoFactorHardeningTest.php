<?php

namespace Rivet\Tests\Feature\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Auth\TwoFactorMethod;
use Rivet\Data\Models\Auth\User;
use Rivet\Mail\BaseMail;
use Rivet\Tests\TestCase;

/**
 * Encrypted secrets, hashed email codes, brute-force limit, TOTP
 * anti-replay, last-method guard and role exemption.
 */
class TwoFactorHardeningTest extends TestCase
{
    private function confirmTotp(User $user): string
    {
        $secret = (new Google2FA)->generateSecretKey();

        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => 'totp',
            'secret' => $secret, 'confirmed_at' => now(),
        ]);

        return $secret;
    }

    private function pendingToken(): string
    {
        return $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->json('data.pending_token');
    }

    public function test_the_totp_secret_is_encrypted_at_rest(): void
    {
        $user = $this->createUser();
        $secret = $this->confirmTotp($user);

        $raw = DB::table('user_two_factor_methods')->value('secret');

        $this->assertNotSame($secret, $raw);
        $this->assertSame($secret, TwoFactorMethod::first()->secret);
    }

    public function test_the_secret_is_never_serialized(): void
    {
        $user = $this->createUser();
        $this->confirmTotp($user);

        $this->assertArrayNotHasKey('secret', TwoFactorMethod::first()->toArray());
    }

    public function test_the_email_code_is_not_stored_in_clear(): void
    {
        Mail::fake();

        $user = $this->createUser();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/2fa/email/enable')->assertStatus(200);

        $code = (string) Mail::sent(BaseMail::class)->last()->viewData['code'];
        $cached = Cache::get("two_factor_email_code:{$user->id}");

        $this->assertNotSame($code, $cached);
        $this->assertStringStartsWith('$', $cached);
    }

    /**
     * Too many wrong codes destroy the pending token.
     */
    public function test_the_pending_token_is_destroyed_after_max_attempts(): void
    {
        config(['two_factor.max_attempts' => 3]);

        $user = $this->createUser();
        $secret = $this->confirmTotp($user);
        $pending = $this->pendingToken();

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/auth/2fa/verify', [
                'pending_token' => $pending, 'method' => 'totp', 'code' => '000000',
            ])->assertStatus(400);
        }

        // Even the right code is now refused: log in again.
        $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $pending, 'method' => 'totp',
            'code' => (new Google2FA)->getCurrentOtp($secret),
        ])->assertStatus(401);
    }

    /**
     * Below the limit, a typo does not lock the user out.
     */
    public function test_a_wrong_code_below_the_limit_keeps_the_pending_token(): void
    {
        $user = $this->createUser();
        $secret = $this->confirmTotp($user);
        $pending = $this->pendingToken();

        $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $pending, 'method' => 'totp', 'code' => '000000',
        ])->assertStatus(400);

        $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $pending, 'method' => 'totp',
            'code' => (new Google2FA)->getCurrentOtp($secret),
        ])->assertStatus(200);
    }

    /**
     * A TOTP code already used cannot be used again (new login).
     */
    public function test_a_totp_code_cannot_be_replayed(): void
    {
        $user = $this->createUser();
        $secret = $this->confirmTotp($user);
        $code = (new Google2FA)->getCurrentOtp($secret);

        $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $this->pendingToken(),
            'method' => 'totp', 'code' => $code,
        ])->assertStatus(200);

        $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $this->pendingToken(),
            'method' => 'totp', 'code' => $code,
        ])->assertStatus(400);
    }

    /**
     * With forced enrollment, the last method cannot be removed.
     */
    public function test_the_last_method_cannot_be_disabled_when_enrollment_is_forced(): void
    {
        config(['two_factor.force_enrollment' => true]);

        $user = $this->createUser();
        $this->confirmTotp($user);

        $this->actingAs($user, 'sanctum')
            ->deleteJson('/api/auth/2fa/totp')->assertStatus(422);

        $this->assertSame(1, $user->twoFactorMethods()->count());
    }

    public function test_a_method_can_be_disabled_when_another_one_remains(): void
    {
        config(['two_factor.force_enrollment' => true]);

        $user = $this->createUser();
        $this->confirmTotp($user);
        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => 'email', 'confirmed_at' => now(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->deleteJson('/api/auth/2fa/totp')->assertStatus(200);

        $this->assertSame(['email'], $user->twoFactorMethods()->pluck('method')->all());
    }

    public function test_the_last_method_can_be_disabled_when_enrollment_is_optional(): void
    {
        $user = $this->createUser();
        $this->confirmTotp($user);

        $this->actingAs($user, 'sanctum')
            ->deleteJson('/api/auth/2fa/totp')->assertStatus(200);

        $this->assertSame(0, $user->twoFactorMethods()->count());
    }

    public function test_a_bypass_role_skips_forced_enrollment(): void
    {
        config([
            'two_factor.force_enrollment' => true,
            'two_factor.bypass_roles' => ['TECH'],
        ]);

        $role = Role::create(['uid' => 'TECH', 'name' => 'Technical']);
        $user = $this->createUser();
        $user->roles()->attach($role->id);

        $response = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ]);

        $this->assertArrayHasKey('token', $response->json('data'));
    }

    /**
     * The 2FA login path prunes expired tokens too.
     */
    public function test_verify_prunes_expired_access_tokens(): void
    {
        $user = $this->createUser();
        $secret = $this->confirmTotp($user);
        $user->createToken('expired', ['*'], now()->subMinute());

        $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $this->pendingToken(), 'method' => 'totp',
            'code' => (new Google2FA)->getCurrentOtp($secret),
        ])->assertStatus(200);

        $this->assertSame(0, $user->tokens()->where('name', 'expired')->count());
    }

    /**
     * Login answers 429 beyond auth.login_throttle attempts per minute.
     */
    public function test_login_is_throttled(): void
    {
        config(['auth.login_throttle' => 2]);
        $this->createUser();

        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/auth/login', [
                'login' => 'jdoe', 'password' => 'wrong',
            ])->assertStatus(400);
        }

        $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->assertStatus(429);
    }

    /**
     * The 2FA routes count per user: a new pending token does not reset
     * the limit.
     */
    public function test_two_factor_routes_are_throttled_per_user(): void
    {
        config(['two_factor.throttle' => 2]);
        $user = $this->createUser();
        $this->confirmTotp($user);

        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/auth/2fa/verify', [
                'pending_token' => $this->pendingToken(),
                'method' => 'totp',
                'code' => '000000',
            ])->assertStatus(400);
        }

        $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $this->pendingToken(),
            'method' => 'totp',
            'code' => '000000',
        ])->assertStatus(429);
    }

    public function test_an_enrollment_token_is_refused_once_a_method_is_confirmed(): void
    {
        config(['two_factor.force_enrollment' => true]);
        $user = $this->createUser();
        $stolen = $this->pendingToken();
        $this->confirmTotp($user);

        $this->postJson('/api/auth/2fa/email/enable', ['pending_token' => $stolen])->assertStatus(401);
    }

    public function test_a_new_password_ends_the_logins_in_progress(): void
    {
        config(['two_factor.force_enrollment' => true]);
        $user = $this->createUser();
        $token = $this->pendingToken();
        $user->update(['password' => 'N3wPassw0rd!']);

        $this->postJson('/api/auth/2fa/totp/setup', ['pending_token' => $token])->assertStatus(401);
    }

    public function test_a_deactivated_user_cannot_finish_a_login(): void
    {
        $user = $this->createUser();
        $secret = $this->confirmTotp($user);
        $token = $this->pendingToken();
        $user->forceFill(['is_active' => false])->save();

        $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $token,
            'method' => 'totp',
            'code' => (new Google2FA)->getCurrentOtp($secret),
        ])->assertStatus(401);
    }
}
