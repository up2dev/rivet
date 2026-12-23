<?php

namespace Rivet\Tests\Feature;

use MongoDB\Laravel\Eloquent\Model as MongoModel;
use Rivet\Tests\TestCase;

class RouteListTest extends TestCase
{
    public function test_routes_can_be_listed_without_the_mongodb_package(): void
    {
        if (class_exists(MongoModel::class)) {
            $this->markTestSkipped('The MongoDB package is installed.');
        }

        $this->artisan('route:list')->assertSuccessful();
        $this->getJson('/api/log')->assertNotFound();
    }
}
