<?php

namespace Rivet\Tests;

use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\SanctumServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Rivet\Data\Models\Auth\User;
use Rivet\Providers\EventServiceProvider;
use Rivet\Providers\LaravelServiceProvider;

/**
 * Boots a Laravel application with Rivet's providers, routes and migrations, on
 * an in-memory SQLite database.
 */
abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            SanctumServiceProvider::class,
            LaravelServiceProvider::class,
            EventServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'mail.from' => ['address' => 'test@example.test', 'name' => 'Rivet Test'],
            'database.default' => 'testing',
            'database.connections.testing' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            ],
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/Migrations');
    }

    /**
     * Create a verified user, without sending any email.
     */
    protected function createUser(string $login = 'jdoe', string $password = 'Passw0rd!'): User
    {
        Mail::fake();

        return User::create([
            'login' => $login,
            'email' => "{$login}@example.test",
            'email_verified_at' => now(),
            'password' => $password,
        ]);
    }
}
