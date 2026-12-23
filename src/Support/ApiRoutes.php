<?php

namespace Rivet\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Rivet\Data\Models\Auth\Permission;

/**
 * The application's API routes with the permission uid protecting each one.
 */
class ApiRoutes
{
    /**
     * @return array<int, array{uri: string, methods: string[], permissions: array<int, array{id: int, uid: string}>, uid: string}>
     */
    public static function all(): array
    {
        $permissions = Permission::all(['id', 'uid'])->keyBy('uid');
        $routes = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! Str::startsWith($route->uri, 'api/')) {
                continue;
            }

            // Every read action of a controller shares one permission.
            $uid = in_array('GET', $route->methods)
                ? Str::beforeLast(ra_to_uid($route), '_')
                : ra_to_uid($route);
            $permission = $permissions->get($uid);

            $routes[] = [
                'uri' => $route->uri,
                'methods' => $route->methods,
                'permissions' => $permission
                    ? [['id' => $permission->id, 'uid' => $permission->uid]]
                    : [],
                'uid' => $uid,
            ];
        }

        return $routes;
    }
}
