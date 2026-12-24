<?php

namespace Rivet\Tests\Feature\Auth;

use Illuminate\Support\Facades\Hash;
use Rivet\Tests\TestCase;

class LoginTest extends TestCase
{
    /**
     * Otherwise the response time tells which accounts exist.
     */
    public function test_an_unknown_login_costs_a_password_check(): void
    {
        Hash::spy()->shouldReceive('make')->andReturn('hash');

        $this->postJson('/api/auth/login', ['login' => 'unknown', 'password' => 'x'])->assertStatus(400);

        Hash::shouldHaveReceived('check')->once();
    }
}
