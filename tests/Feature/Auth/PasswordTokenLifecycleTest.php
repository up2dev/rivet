<?php

namespace Rivet\Tests\Feature\Auth;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Rivet\Data\Models\Auth\User;
use Rivet\Data\Models\Token;
use Rivet\Mail\BaseMail;
use Rivet\Tests\TestCase;

/**
 * Password creation/reset tokens (the 'tokens' table): validity,
 * purpose, single use, revocation, anti-enumeration and pruning.
 */
class PasswordTokenLifecycleTest extends TestCase
{
    private function token(User $user, string $purpose, $expires_at): string
    {
        $plain = Token::generateTokenString();

        $user->pwdTokens()->create([
            'purpose' => $purpose,
            'name' => "{$purpose}-test",
            'token' => $plain,
            'expires_at' => $expires_at,
        ]);

        return $plain;
    }

    private function renew(string $plain, string $password = 'NewPassw0rd!')
    {
        return $this->postJson("/api/auth/pwd/{$plain}", [
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    /**
     * Regression: the old check only read the minutes component of the
     * interval, so a token expired for exactly N hours (and < 1 min)
     * was still accepted.
     */
    public function test_a_token_expired_for_whole_hours_is_rejected(): void
    {
        $user = $this->createUser(password: 'OldPassw0rd!');
        $plain = $this->token(
            $user, Token::PURPOSE_PWD_FORGOT,
            now()->subHours(2)->subSeconds(30)
        );

        $this->renew($plain)->assertStatus(500);
        $this->assertTrue(Hash::check('OldPassw0rd!', $user->fresh()->password));
    }

    public function test_a_token_expired_for_a_few_minutes_is_rejected(): void
    {
        $user = $this->createUser(password: 'OldPassw0rd!');
        $plain = $this->token(
            $user, Token::PURPOSE_PWD_FORGOT, now()->subMinutes(3)
        );

        $this->renew($plain)->assertStatus(500);
    }

    /**
     * A token of another purpose must never set a password.
     */
    public function test_a_token_with_another_purpose_cannot_set_a_password(): void
    {
        $user = $this->createUser(password: 'OldPassw0rd!');
        $plain = $this->token($user, 'email_verify', now()->addHour());

        $this->renew($plain)->assertStatus(500);
        $this->assertTrue(Hash::check('OldPassw0rd!', $user->fresh()->password));
    }

    public function test_a_password_creation_token_sets_the_password(): void
    {
        $user = $this->createUser(password: 'OldPassw0rd!');
        $plain = $this->token(
            $user, Token::PURPOSE_PWD_CREATE, now()->addHour()
        );

        $this->renew($plain)->assertStatus(200);
        $this->assertTrue(Hash::check('NewPassw0rd!', $user->fresh()->password));
    }

    /**
     * A soft-deleted user cannot use a pending link.
     */
    public function test_a_soft_deleted_user_cannot_use_a_pending_link(): void
    {
        $user = $this->createUser(password: 'OldPassw0rd!');
        $plain = $this->token(
            $user, Token::PURPOSE_PWD_FORGOT, now()->addHour()
        );
        $user->delete();

        $this->renew($plain)->assertStatus(500);
    }

    /**
     * A successful renewal revokes every pending password link and,
     * by default, every open session.
     */
    public function test_a_successful_renewal_revokes_other_links_and_sessions(): void
    {
        $user = $this->createUser(password: 'OldPassw0rd!');
        $user->createToken('old-session');
        $other = $this->token($user, Token::PURPOSE_PWD_CREATE, now()->addHour());
        $plain = $this->token($user, Token::PURPOSE_PWD_FORGOT, now()->addHour());

        $this->renew($plain)->assertStatus(200);

        $this->assertSame(0, $user->pwdTokens()->count());
        $this->assertSame(0, $user->tokens()->count());
        $this->renew($other, 'Another1!')->assertStatus(500);
    }

    public function test_sessions_are_kept_when_revocation_is_disabled(): void
    {
        config(['auth.pwd_reset_revokes_sessions' => false]);

        $user = $this->createUser(password: 'OldPassw0rd!');
        $user->createToken('old-session');
        $plain = $this->token($user, Token::PURPOSE_PWD_FORGOT, now()->addHour());

        $this->renew($plain)->assertStatus(200);

        $this->assertSame(1, $user->tokens()->count());
    }

    /**
     * Unknown login: same answer as a known one, and no email.
     */
    public function test_forgot_does_not_reveal_whether_a_login_exists(): void
    {
        $this->createUser(password: 'OldPassw0rd!');
        Mail::fake();

        $known = $this->postJson('/api/auth/pwd/forgot', ['login' => 'jdoe']);
        $unknown = $this->postJson('/api/auth/pwd/forgot', ['login' => 'nobody']);

        $known->assertStatus(200);
        $unknown->assertStatus(200);
        $this->assertSame($known->json('data'), $unknown->json('data'));
        Mail::assertSent(BaseMail::class, 1);
    }

    /**
     * Only the last "forgot password" link works.
     */
    public function test_a_new_forgot_request_revokes_the_previous_link(): void
    {
        Mail::fake();

        $user = $this->createUser(password: 'OldPassw0rd!');

        $this->postJson('/api/auth/pwd/forgot', ['login' => 'jdoe']);
        $first = Mail::sent(BaseMail::class)->last()->viewData['token'];
        $this->postJson('/api/auth/pwd/forgot', ['login' => 'jdoe']);
        $second = Mail::sent(BaseMail::class)->last()->viewData['token'];

        $this->assertNotSame($first, $second);
        $this->assertSame(
            1, $user->pwdTokens()->forPurpose(Token::PURPOSE_PWD_FORGOT)->count()
        );
        $this->renew($first)->assertStatus(500);
        $this->renew($second)->assertStatus(200);
    }

    /**
     * The emailed expiry date is the real one, not the creation date.
     */
    public function test_the_email_shows_the_real_expiry_date(): void
    {
        Mail::fake();
        config(['auth.pwd_token_validity' => 30]);

        $this->createUser(password: 'OldPassw0rd!');
        $this->postJson('/api/auth/pwd/forgot', ['login' => 'jdoe']);

        $this->assertEqualsWithDelta(
            now()->addMinutes(30)->getTimestamp(),
            Mail::sent(BaseMail::class)->last()->viewData['token_expires_at']->getTimestamp(),
            5
        );
    }

    /**
     * Regression: while the password was empty, EVERY save of the user
     * generated a new link and a new email.
     */
    public function test_the_password_creation_link_is_sent_only_once(): void
    {
        Mail::fake();
        config(['mail.is_forcing_password_creation' => true]);

        $user = User::create([
            'login' => 'newbie', 'email' => 'newbie@example.test',
            'email_verified_at' => now(),
        ]);

        $user->login = 'newbie2';
        $user->save();
        $user->save();

        $this->assertSame(
            1, $user->pwdTokens()->forPurpose(Token::PURPOSE_PWD_CREATE)->count()
        );
        $this->assertCount(
            1, Mail::sent(BaseMail::class, fn ($mail) => isset($mail->viewData['token']))
        );
    }

    /**
     * Once the first link has expired, a new one can be sent.
     */
    public function test_an_expired_creation_link_is_replaced_on_next_save(): void
    {
        Mail::fake();
        config(['mail.is_forcing_password_creation' => true]);

        $user = User::create([
            'login' => 'newbie', 'email' => 'newbie@example.test',
            'email_verified_at' => now(),
        ]);
        $user->pwdTokens()->update(['expires_at' => now()->subMinute()]);

        $user->save();

        $this->assertSame(
            1, $user->pwdTokens()->forPurpose(Token::PURPOSE_PWD_CREATE)->valid()->count()
        );
        $this->assertSame(1, $user->pwdTokens()->count());
    }

    public function test_force_deleting_a_user_removes_its_tokens(): void
    {
        $user = $this->createUser(password: 'OldPassw0rd!');
        $this->token($user, Token::PURPOSE_PWD_FORGOT, now()->addHour());

        $user->forceDelete();

        $this->assertSame(0, Token::count());
    }

    /**
     * Expired tokens are removed by `model:prune`.
     */
    public function test_expired_tokens_are_prunable(): void
    {
        $user = $this->createUser(password: 'OldPassw0rd!');
        $this->token($user, Token::PURPOSE_PWD_FORGOT, now()->subMinute());
        $this->token($user, Token::PURPOSE_PWD_CREATE, now()->addHour());

        Artisan::call('model:prune', ['--model' => [Token::class]]);

        $this->assertSame(1, Token::count());
        $this->assertSame(Token::PURPOSE_PWD_CREATE, Token::first()->purpose);
    }

    /**
     * Only the hash of the token is stored.
     */
    public function test_only_the_token_hash_is_stored(): void
    {
        $user = $this->createUser(password: 'OldPassw0rd!');
        $plain = $this->token($user, Token::PURPOSE_PWD_FORGOT, now()->addHour());

        $stored = Token::first()->getAttributes()['token'];

        $this->assertNotSame($plain, $stored);
        $this->assertSame(hash('sha256', $plain), $stored);
    }
}
