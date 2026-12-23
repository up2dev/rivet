<?php

namespace Rivet\Tests\Feature\Auth;

use Rivet\Data\Models\Auth\User;
use Rivet\Tests\TestCase;

/**
 * The case of the login matters only with auth.login_case_sensitive.
 */
class LoginCaseSensitivityTest extends TestCase
{
    public function test_login_is_case_insensitive_by_default(): void
    {
        User::create([
            'login' => 'JDoe',
            'email' => 'jdoe@example.test',
            'email_verified_at' => now(),
            'password' => 'Passw0rd!',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ]);

        $response->assertStatus(200);
    }

    public function test_login_becomes_case_sensitive_via_config(): void
    {
        config(['auth.login_case_sensitive' => true]);

        User::create([
            'login' => 'JDoe',
            'email' => 'jdoe2@example.test',
            'email_verified_at' => now(),
            'password' => 'Passw0rd!',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ]);

        $response->assertStatus(400);
    }
}
