<?php

namespace Rivet\Tests\Fixtures\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Rivet\Http\Controllers\BaseController;

/**
 * Invokable, without model or repository.
 */
class StatsController extends BaseController
{
    public function __invoke(Request $request): JsonResponse
    {
        return $this->respond(['method' => $request->method()]);
    }
}
