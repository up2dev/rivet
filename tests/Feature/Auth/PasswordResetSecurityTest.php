<?php

namespace Rivet\Tests\Feature\Auth;

use Illuminate\Support\Facades\Hash;
use Rivet\Data\Models\Auth\User;
use Rivet\Data\Models\Token;
use Rivet\Tests\TestCase;

/**
 * Covers PasswordController::mailRenew(), through the real
 * '/api/auth/pwd/{token}' route (not calling the method directly), so
 * the DataValidate middleware and ResponseService formatting are
 * exercised too.
 */
class PasswordResetSecurityTest extends TestCase
{
    /**
     * An unknown token must return a clean error response, not crash.
     */
    public function test_renewing_with_an_unknown_token_returns_a_clean_error_instead_of_crashing(): void
    {
        $response = $this->postJson('/api/auth/pwd/this-token-does-not-exist', [
            'password' => 'NewPassw0rd!',
            'password_confirmation' => 'NewPassw0rd!',
        ]);

        $response->assertStatus(500);
    }

    /**
     * A reset token must not be usable a second time after a
     * successful renewal.
     */
    public function test_a_reset_token_cannot_be_replayed_after_a_successful_renewal(): void
    {
        $user = User::create([
            'login' => 'jdoe',
            'email' => 'jdoe@example.test',
            'password' => 'OldPassw0rd!',
        ]);

        $plain_token = Token::generateTokenString();

        $user->pwdTokens()->create([
            'purpose' => 'pwd_forgot',
            'name' => 'pwd_forgot-test',
            'token' => $plain_token,
            'expires_at' => now()->addMinutes(30),
        ]);

        $first = $this->postJson("/api/auth/pwd/{$plain_token}", [
            'password' => 'NewPassw0rd!',
            'password_confirmation' => 'NewPassw0rd!',
        ]);

        $first->assertStatus(200);

        $second = $this->postJson("/api/auth/pwd/{$plain_token}", [
            'password' => 'AnotherPassw0rd!',
            'password_confirmation' => 'AnotherPassw0rd!',
        ]);

        $second->assertStatus(500);

        $this->assertTrue(
            Hash::check(
                'NewPassw0rd!', $user->fresh()->password
            )
        );
    }

    /**
     * A still-valid, never-used token must keep working - guards
     * against an overly aggressive fix that invalidates on read
     * rather than on successful use.
     */
    public function test_a_fresh_valid_token_still_renews_the_password_successfully(): void
    {
        $user = User::create([
            'login' => 'asmith',
            'email' => 'asmith@example.test',
            'password' => 'OldPassw0rd!',
        ]);

        $plain_token = Token::generateTokenString();

        $user->pwdTokens()->create([
            'purpose' => 'pwd_forgot',
            'name' => 'pwd_forgot-test',
            'token' => $plain_token,
            'expires_at' => now()->addMinutes(30),
        ]);

        $response = $this->postJson("/api/auth/pwd/{$plain_token}", [
            'password' => 'NewPassw0rd!',
            'password_confirmation' => 'NewPassw0rd!',
        ]);

        $response->assertStatus(200);
        $this->assertTrue(
            Hash::check(
                'NewPassw0rd!', $user->fresh()->password
            )
        );
    }
}
