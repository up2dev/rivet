<?php

namespace Rivet\Tests\Feature\Auth;

use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Rivet\Data\Models\Auth\TwoFactorMethod;
use Rivet\Data\Models\Auth\User;
use Rivet\Mail\BaseMail;
use Rivet\Services\TwoFactorService;
use Rivet\Tests\TestCase;

/**
 * Covers recovery codes, the administrator reset command, and the
 * refusal of pending 'verify' tokens on enrollment routes.
 */
class TwoFactorRecoveryTest extends TestCase
{
    private function confirm(User $user, string $method = 'totp'): string
    {
        $secret = (new Google2FA)->generateSecretKey();

        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => $method,
            'secret' => $method === 'totp' ? $secret : null, 'confirmed_at' => now(),
        ]);

        return $secret;
    }

    private function login(): array
    {
        return $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->json('data');
    }

    private function bearer(User $user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    /**
     * A pending 'verify' token only proves the password: it must not
     * allow enrolling a new method, which would bypass the second factor.
     */
    public function test_a_verify_token_cannot_enroll_a_new_method(): void
    {
        config(['two_factor.available_methods' => ['totp', 'email']]);
        Mail::fake();

        $user = $this->createUser();
        $this->confirm($user, 'email');
        $token = $this->login()['pending_token'];

        $this->postJson('/api/auth/2fa/totp/setup', ['pending_token' => $token])
            ->assertStatus(401);
        $this->postJson('/api/auth/2fa/totp/confirm', [
            'pending_token' => $token, 'code' => '000000',
        ])->assertStatus(401);

        $this->assertFalse(
            $user->twoFactorMethods()->where('method', 'totp')->exists()
        );
    }

    /**
     * Requesting an email code still works with a 'verify' token.
     */
    public function test_a_verify_token_can_request_an_email_code(): void
    {
        Mail::fake();

        $user = $this->createUser();
        $this->confirm($user, 'email');

        $this->postJson('/api/auth/2fa/email/challenge', [
            'pending_token' => $this->login()['pending_token'],
        ])->assertStatus(200);

        Mail::assertSent(BaseMail::class);
    }

    public function test_a_challenge_needs_a_method_of_the_user(): void
    {
        Mail::fake();

        $user = $this->createUser();
        $this->confirm($user);
        $user->twoFactorMethods()->create(['method' => 'email']);

        $this->postJson('/api/auth/2fa/email/challenge', [
            'pending_token' => $this->login()['pending_token'],
        ])->assertStatus(404);

        Mail::assertNothingSent();
    }

    /**
     * The first confirmed method returns recovery codes once; the next
     * one returns none.
     */
    public function test_recovery_codes_are_returned_on_the_first_confirmed_method_only(): void
    {
        $user = $this->createUser();
        $bearer = $this->bearer($user);

        $secret = $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/totp/setup')->json('data.secret');

        $response = $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/totp/confirm', [
                'code' => (new Google2FA)->getCurrentOtp($secret),
            ]);

        $response->assertStatus(200);
        $this->assertCount(10, $response->json('data.recovery_codes'));
        $this->assertSame(10, $user->twoFactorRecoveryCodes()->count());

        Mail::fake();

        $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/email/setup');

        $code = (string) Mail::sent(BaseMail::class)->last()->viewData['code'];

        $response = $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/email/confirm', ['code' => $code]);

        $response->assertStatus(200);
        $this->assertNull($response->json('data.recovery_codes'));
    }

    /**
     * Forced enrollment returns the codes alongside the Sanctum token.
     */
    public function test_forced_enrollment_returns_recovery_codes_with_the_token(): void
    {
        config(['two_factor.force_enrollment' => true]);

        $this->createUser();
        $token = $this->login()['pending_token'];

        $secret = $this->postJson('/api/auth/2fa/totp/setup', [
            'pending_token' => $token,
        ])->json('data.secret');

        $response = $this->postJson('/api/auth/2fa/totp/confirm', [
            'pending_token' => $token,
            'code' => (new Google2FA)->getCurrentOtp($secret),
        ]);

        $response->assertStatus(200);
        $this->assertArrayHasKey('token', $response->json('data'));
        $this->assertCount(10, $response->json('data.recovery_codes'));
    }

    /**
     * A recovery code completes login once, then is refused; the user
     * is warned by email.
     */
    public function test_a_recovery_code_completes_login_once(): void
    {
        Mail::fake();

        $user = $this->createUser();
        $this->confirm($user);
        $codes = app(TwoFactorService::class)
            ->generateRecoveryCodes($user);

        $pending = $this->login();
        $this->assertContains('recovery', $pending['methods']);

        $response = $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $pending['pending_token'],
            'method' => 'recovery',
            'code' => strtoupper($codes[0]),
        ]);

        $response->assertStatus(200);
        $this->assertArrayHasKey('token', $response->json('data'));
        $this->assertSame(9, $user->twoFactorRecoveryCodes()->count());
        Mail::assertSent(BaseMail::class);

        $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $this->login()['pending_token'],
            'method' => 'recovery',
            'code' => $codes[0],
        ])->assertStatus(400);
    }

    /**
     * Regenerating requires the password and replaces the old codes.
     */
    public function test_regenerating_recovery_codes_requires_the_password(): void
    {
        $user = $this->createUser();
        $this->confirm($user);
        $old = app(TwoFactorService::class)
            ->generateRecoveryCodes($user);
        $bearer = $this->bearer($user);

        $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/recovery-codes', ['password' => 'wrong'])
            ->assertStatus(400);

        $response = $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/recovery-codes', ['password' => 'Passw0rd!']);

        $response->assertStatus(200);
        $this->assertCount(10, $response->json('data.recovery_codes'));
        $this->assertFalse(
            app(TwoFactorService::class)->useRecoveryCode($user, $old[0])
        );
    }

    /**
     * Disabling the last method also removes the recovery codes.
     */
    public function test_disabling_the_last_method_removes_recovery_codes(): void
    {
        $user = $this->createUser();
        $this->confirm($user);
        app(TwoFactorService::class)->generateRecoveryCodes($user);

        $this->withHeader('Authorization', "Bearer {$this->bearer($user)}")
            ->deleteJson('/api/auth/2fa/totp')
            ->assertStatus(200);

        $this->assertSame(0, $user->twoFactorRecoveryCodes()->count());
    }

    /**
     * The reset command removes methods, codes and sessions.
     */
    public function test_the_reset_command_clears_two_factor_and_sessions(): void
    {
        $user = $this->createUser();
        $this->confirm($user);
        app(TwoFactorService::class)->generateRecoveryCodes($user);
        $this->bearer($user);

        $this->artisan('rivet:2fa:reset', ['login' => 'jdoe', '--force' => true])
            ->assertExitCode(0);

        $this->assertSame(0, $user->twoFactorMethods()->count());
        $this->assertSame(0, $user->twoFactorRecoveryCodes()->count());
        $this->assertSame(0, $user->tokens()->count());
    }
}
