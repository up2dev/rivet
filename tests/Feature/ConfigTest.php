<?php

namespace Rivet\Tests\Feature;

use Orchestra\Testbench\Attributes\DefineEnvironment;
use Rivet\Tests\TestCase;

class ConfigTest extends TestCase
{
    public function test_the_sanctum_guard_needs_no_configuration(): void
    {
        $token = $this->createUser()->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/auth')->assertOk()->assertJsonPath('data.login', 'jdoe');
        $this->app['auth']->forgetGuards();
        $this->withToken('wrong')->getJson('/api/auth')->assertUnauthorized();
    }

    #[DefineEnvironment('reportSqlDuration')]
    public function test_the_sql_duration_is_reported_when_enabled(): void
    {
        $response = $this->postJson('/api/auth/login', ['login' => 'nobody', 'password' => 'x']);

        $this->assertGreaterThan(0, $response->json('meta.sql_duration'));
    }

    protected function reportSqlDuration($app): void
    {
        $app['config']->set('logs.sql_duration', true);
    }

    public function test_the_accept_header_of_axios_and_browsers_is_understood(): void
    {
        $this->post('/api/auth/login', ['login' => 'a', 'password' => 'b'], [
            'Accept' => 'application/json, text/plain, */*',
        ])->assertBadRequest()->assertJsonPath('meta.success', false);

        $this->actingAs($this->createUser(), 'sanctum')
            ->get('/api/auth', ['Accept' => 'application/json, text/plain, */*'])
            ->assertOk()->assertJsonPath('data.login', 'jdoe');
    }
}
