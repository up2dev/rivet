<?php
/**
 * TwoFactorRecoveryTest class file
 *
 * PHP Version 8.1
 *
 * @category Test
 * @package  Rivet\Tests\Feature\Auth
 * @license  https://opensource.org/licenses/MIT MIT License
 */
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
 *
 * @category Test
 * @package  Rivet\Tests\Feature\Auth
 * @license  https://opensource.org/licenses/MIT MIT License
 */
class TwoFactorRecoveryTest extends TestCase
{
    /**
     * @return User
     */
    private function _createUser(): User
    {
        return User::create([
            'login'             => 'jdoe',
            'email'             => 'jdoe@example.test',
            'email_verified_at' => now(),
            'password'          => 'Passw0rd!'
        ]);
    }

    /**
     * @param User   $user   The user
     * @param string $method The method name
     *
     * @return string The TOTP secret
     */
    private function _confirm(User $user, string $method = 'totp'): string
    {
        $secret = (new Google2FA())->generateSecretKey();

        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => $method,
            'secret' => $method === 'totp'? $secret: null, 'confirmed_at' => now()
        ]);

        return $secret;
    }

    /**
     * @return array The login response data
     */
    private function _login(): array
    {
        return $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!'
        ])->json('data');
    }

    /**
     * @return string A full Sanctum token
     */
    private function _bearer(User $user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    /**
     * A pending 'verify' token only proves the password: it must not
     * allow enrolling a new method, which would bypass the second factor.
     *
     * @return void
     */
    public function testAVerifyTokenCannotEnrollANewMethod(): void
    {
        config([ 'two_factor.available_methods' => [ 'totp', 'email' ] ]);
        Mail::fake();

        $user = $this->_createUser();
        $this->_confirm($user, 'email');
        $token = $this->_login()['pending_token'];

        $this->postJson('/api/auth/2fa/totp/setup', [ 'pending_token' => $token ])
            ->assertStatus(401);
        $this->postJson('/api/auth/2fa/totp/confirm', [
            'pending_token' => $token, 'code' => '000000'
        ])->assertStatus(401);

        $this->assertFalse(
            $user->twoFactorMethods()->where('method', 'totp')->exists()
        );
    }

    /**
     * Requesting an email code still works with a 'verify' token.
     *
     * @return void
     */
    public function testAVerifyTokenCanRequestAnEmailCode(): void
    {
        Mail::fake();

        $user = $this->_createUser();
        $this->_confirm($user, 'email');

        $this->postJson('/api/auth/2fa/email/request-code', [
            'pending_token' => $this->_login()['pending_token']
        ])->assertStatus(200);

        Mail::assertSent(BaseMail::class);
    }

    /**
     * The first confirmed method returns recovery codes once; the next
     * one returns none.
     *
     * @return void
     */
    public function testRecoveryCodesAreReturnedOnTheFirstConfirmedMethodOnly(): void
    {
        $user = $this->_createUser();
        $bearer = $this->_bearer($user);

        $secret = $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/totp/setup')->json('data.secret');

        $response = $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/totp/confirm', [
                'code' => (new Google2FA())->getCurrentOtp($secret)
            ]);

        $response->assertStatus(200);
        $this->assertCount(10, $response->json('data.recovery_codes'));
        $this->assertSame(10, $user->twoFactorRecoveryCodes()->count());

        Mail::fake();

        $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/email/enable');

        $code = (string) Mail::sent(BaseMail::class)->last()->code;

        $response = $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/email/confirm', [ 'code' => $code ]);

        $response->assertStatus(200);
        $this->assertNull($response->json('data.recovery_codes'));
    }

    /**
     * Forced enrollment returns the codes alongside the Sanctum token.
     *
     * @return void
     */
    public function testForcedEnrollmentReturnsRecoveryCodesWithTheToken(): void
    {
        config([ 'two_factor.force_enrollment' => true ]);

        $this->_createUser();
        $token = $this->_login()['pending_token'];

        $secret = $this->postJson('/api/auth/2fa/totp/setup', [
            'pending_token' => $token
        ])->json('data.secret');

        $response = $this->postJson('/api/auth/2fa/totp/confirm', [
            'pending_token' => $token,
            'code'          => (new Google2FA())->getCurrentOtp($secret)
        ]);

        $response->assertStatus(200);
        $this->assertArrayHasKey('token', $response->json('data'));
        $this->assertCount(10, $response->json('data.recovery_codes'));
    }

    /**
     * A recovery code completes login once, then is refused; the user
     * is warned by email.
     *
     * @return void
     */
    public function testARecoveryCodeCompletesLoginOnce(): void
    {
        Mail::fake();

        $user = $this->_createUser();
        $this->_confirm($user);
        $codes = app(TwoFactorService::class)
            ->generateRecoveryCodes($user);

        $pending = $this->_login();
        $this->assertContains('recovery', $pending['methods']);

        $response = $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $pending['pending_token'],
            'method'        => 'recovery',
            'code'          => strtoupper($codes[0])
        ]);

        $response->assertStatus(200);
        $this->assertArrayHasKey('token', $response->json('data'));
        $this->assertSame(9, $user->twoFactorRecoveryCodes()->count());
        Mail::assertSent(BaseMail::class);

        $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $this->_login()['pending_token'],
            'method'        => 'recovery',
            'code'          => $codes[0]
        ])->assertStatus(400);
    }

    /**
     * Regenerating requires the password and replaces the old codes.
     *
     * @return void
     */
    public function testRegeneratingRecoveryCodesRequiresThePassword(): void
    {
        $user = $this->_createUser();
        $this->_confirm($user);
        $old = app(TwoFactorService::class)
            ->generateRecoveryCodes($user);
        $bearer = $this->_bearer($user);

        $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/recovery-codes', [ 'password' => 'wrong' ])
            ->assertStatus(400);

        $response = $this->withHeader('Authorization', "Bearer {$bearer}")
            ->postJson('/api/auth/2fa/recovery-codes', [ 'password' => 'Passw0rd!' ]);

        $response->assertStatus(200);
        $this->assertCount(10, $response->json('data.recovery_codes'));
        $this->assertFalse(
            app(TwoFactorService::class)->useRecoveryCode($user, $old[0])
        );
    }

    /**
     * Disabling the last method also removes the recovery codes.
     *
     * @return void
     */
    public function testDisablingTheLastMethodRemovesRecoveryCodes(): void
    {
        $user = $this->_createUser();
        $this->_confirm($user);
        app(TwoFactorService::class)->generateRecoveryCodes($user);

        $this->withHeader('Authorization', "Bearer {$this->_bearer($user)}")
            ->deleteJson('/api/auth/2fa/totp')
            ->assertStatus(200);

        $this->assertSame(0, $user->twoFactorRecoveryCodes()->count());
    }

    /**
     * The reset command removes methods, codes and sessions.
     *
     * @return void
     */
    public function testTheResetCommandClearsTwoFactorAndSessions(): void
    {
        $user = $this->_createUser();
        $this->_confirm($user);
        app(TwoFactorService::class)->generateRecoveryCodes($user);
        $this->_bearer($user);

        $this->artisan('rivet:2fa:reset', [ 'login' => 'jdoe', '--force' => true ])
            ->assertExitCode(0);

        $this->assertSame(0, $user->twoFactorMethods()->count());
        $this->assertSame(0, $user->twoFactorRecoveryCodes()->count());
        $this->assertSame(0, $user->tokens()->count());
    }
}
