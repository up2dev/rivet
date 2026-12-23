<?php

namespace Rivet\Contracts\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Rivet\Data\Models\Auth\User;

/**
 * Extra step between a valid password and the access token. The container binds
 * TwoFactorLoginChallenger by default; the application can bind its own.
 */
interface LoginChallenger
{
    /**
     * @return JsonResponse|null The response to send instead of the access token,
     *                           or null to let the login go on
     */
    public function challenge(User $user, Request $request): ?JsonResponse;
}
