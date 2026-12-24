<?php

namespace Rivet\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Rivet\Contracts\Auth\LoginChallenger;
use Rivet\Data\Models\Auth\User;
use Rivet\Http\Controllers\BaseController;
use Rivet\Services\AccessTokenService;

class AuthController extends BaseController
{
    /**
     * POST /auth/login
     */
    public function login(Request $request): JsonResponse
    {
        $user = User::findByLogin((string) $request->input('login'));

        // Also checked for an unknown login: the response time must not tell which accounts exist.
        $hash = $user?->password
            ?? Cache::rememberForever('rivet:unused_password', fn () => Hash::make(Str::random(32)));

        if (! Hash::check((string) $request->input('password'), $hash) || is_null($user)) {
            return $this->respond(trans('rivet::auth.failed'), 400);
        }

        if (! $user->is_active) {
            return $this->respond(trans('rivet::auth.inactive'), 400);
        }

        if (config('auth.is_mail_locked') && is_null($user->email_verified_at)) {
            return $this->respond(trans('rivet::auth.email'), 400);
        }

        $challenge = app()->bound(LoginChallenger::class)
            ? app(LoginChallenger::class)->challenge($user, $request)
            : null;

        return $challenge ?? $this->respond(app(AccessTokenService::class)->issue($user, $request));
    }

    /**
     * GET /auth/refresh
     */
    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->currentAccessToken()->delete();

        return $this->respond(app(AccessTokenService::class)->issue($user, $request, false));
    }

    /**
     * GET /auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->respond(trans('rivet::auth.logout'));
    }
}
