<?php

namespace Rivet\Tests\Feature\Middleware;

use Illuminate\Support\Facades\Route;
use Rivet\Http\Middleware\Authenticate;
use Rivet\Tests\TestCase;

/**
 * The authentication middleware alias and the uids it relies on.
 */
class MiddlewareAliasTest extends TestCase
{
    public function test_rivet_auth_is_the_authentication_alias(): void
    {
        $aliases = $this->app['router']->getMiddleware();

        $this->assertSame(Authenticate::class, $aliases['rivet.auth'] ?? null);
    }

    public function test_protected_routes_use_the_alias(): void
    {
        $route = Route::getRoutes()->match(
            request()->create('/api/auth/logout', 'GET')
        );

        $this->assertContains('rivet.auth:sanctum', $route->gatherMiddleware());
    }
}
