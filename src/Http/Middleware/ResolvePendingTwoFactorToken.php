<?php

namespace Rivet\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Rivet\Services\TwoFactorService;

/**
 * Attaches to the request the user and intent of its 'pending_token', if
 * any. Not a gate: TwoFactorController decides what each route accepts.
 */
class ResolvePendingTwoFactorToken
{
    public function __construct(private readonly TwoFactorService $service) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $token = (string) $request->input('pending_token');
        $payload = $this->service->resolvePendingToken($token);
        $user = $payload ? config('crud.user_model')::find($payload['user_id']) : null;

        if (! is_null($user)) {
            $request->attributes->set('two_factor_pending_user', $user);
            $request->attributes->set('two_factor_pending_intent', $payload['intent']);
            $request->attributes->set('two_factor_pending_token', $token);
        }

        return $next($request);
    }
}
