<?php

namespace Rivet\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Rivet\Support\ApiRoutes;

class RouteController extends BaseController
{
    /**
     * List the API routes with their permissions.
     */
    public function routes(Request $request): JsonResponse
    {
        return $this->respond(ApiRoutes::all());
    }
}
