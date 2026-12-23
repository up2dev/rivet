<?php

namespace Rivet\Tests\Feature\Repositories;

use Rivet\Exceptions\InvalidQueryFilterException;
use Rivet\Tests\Fixtures\Http\Controllers\WidgetController;
use Rivet\Tests\TestCase;

/**
 * Covers the filter DSL's input validation: an unknown filter key, an
 * unknown operator, or a malformed 'in'/'btw' value now throws
 * InvalidQueryFilterException instead of silently building an
 * incorrect or empty query.
 */
class InvalidQueryFilterExceptionTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->middleware('api')->group(function ($router) {
            $router->get('widgets', [WidgetController::class, 'list']);
        });
    }

    public function test_unknown_filter_key_throws(): void
    {
        $this->withoutExceptionHandling();
        $this->expectException(InvalidQueryFilterException::class);

        $this->getJson('widgets?filters=nonexistent:eq(foo)');
    }

    public function test_unknown_operator_throws(): void
    {
        $this->withoutExceptionHandling();
        $this->expectException(InvalidQueryFilterException::class);

        $this->getJson('widgets?filters=name:bogus(foo)');
    }

    public function test_malformed_between_value_throws(): void
    {
        $this->withoutExceptionHandling();
        $this->expectException(InvalidQueryFilterException::class);

        $this->getJson('widgets?filters=id:btw(1)');
    }
}
