<?php

namespace Rivet\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Support\Str;
use Rivet\Data\Models\Auth\Permission;
use Rivet\Services\ResponseService;

/**
 * Authenticates the request, then checks the permission of the route: a
 * route without registered permission is open to any authenticated user.
 */
class Authenticate extends Middleware
{
    public function handle($request, Closure $next, ...$guards)
    {
        $this->authenticate($request, $guards);

        $user = auth()->user();
        $route = $request->route();

        // api/auth is the current user's own profile.
        if ($route->uri === 'api/auth') {
            $route->setParameter('uid', $user->id);
        }

        if (! $user->is_active) {
            return new ResponseService(trans('rivet::auth.inactive'), 400)->format();
        }

        if (config('auth.is_mail_locked') && is_null($user->email_verified_at)) {
            return new ResponseService(trans('rivet::auth.email'), 400)->format();
        }

        $uids = $this->findPermissionUids(ra_to_uid($route));

        if (! empty($uids) && ! $this->hasPermission($user, $uids)) {
            return new ResponseService(trans('rivet::auth.403'), 403)->format();
        }

        return $next($request);
    }

    /**
     * The registered permissions of an action or, failing that, of its controller.
     *
     * @return string[]
     */
    private function findPermissionUids(string $uid): array
    {
        $controller = Str::beforeLast($uid, '_');
        $uids = Permission::where('uid', 'LIKE', "{$controller}%")->pluck('uid');

        return $uids->contains($uid)
            ? [$uid]
            : $uids->filter(
                fn (string $other) => $other === $controller || Str::startsWith($other, "{$controller}_")
            )->values()->all();
    }

    /**
     * @param  string[]  $uids
     */
    private function hasPermission(mixed $user, array $uids): bool
    {
        return $user->roles()->whereHas(
            'permissions', fn ($query) => $query->whereIn('uid', $uids)
        )->exists();
    }
}
