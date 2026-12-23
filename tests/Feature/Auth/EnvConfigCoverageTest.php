<?php

namespace Rivet\Tests\Feature\Auth;

use Rivet\Data\Models\Auth\User;
use Rivet\Data\Models\Token;
use Rivet\Tests\TestCase;

/**
 * The password tokens follow their configuration.
 */
class EnvConfigCoverageTest extends TestCase
{
    public function test_forgot_password_uses_the_configured_token_validity(): void
    {
        config(['auth.pwd_token_validity' => 45]);

        $user = User::create([
            'login' => 'jdoe', 'email' => 'jdoe@example.test',
            'email_verified_at' => now(), 'password' => 'Passw0rd!',
        ]);

        $this->postJson('/api/auth/pwd/forgot', ['login' => 'jdoe'])
            ->assertStatus(200);

        $token = $user->pwdTokens()->where('purpose', 'pwd_forgot')->first();

        $this->assertNotNull($token);
        $this->assertEqualsWithDelta(
            now()->addMinutes(45)->timestamp,
            $token->expires_at->timestamp,
            5
        );
    }

    public function test_generated_token_strings_use_the_configured_prefix(): void
    {
        config(['auth.token_prefix' => 'RVT-']);

        $this->assertStringStartsWith('RVT-', Token::generateTokenString());
    }
}
