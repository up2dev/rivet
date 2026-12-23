<?php

namespace Rivet\Tests\Unit;

use Rivet\Exceptions\ClassResolutionException;
use Rivet\Http\Controllers\BaseController;
use Rivet\Tests\TestCase;

/**
 * Has no repository.
 */
class ControllerWithNoMatchingRepository extends BaseController {}

class BaseControllerRepositoryResolutionTest extends TestCase
{
    public function test_it_throws_a_clear_exception_when_no_repository_can_be_resolved(): void
    {
        $this->expectException(ClassResolutionException::class);
        $this->expectExceptionMessage('ControllerWithNoMatchingRepository');

        $controller = new ControllerWithNoMatchingRepository;
        $controller->list($this->app['request']);
    }
}
