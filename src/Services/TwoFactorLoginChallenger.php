<?php

namespace Rivet\Services;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Rivet\Contracts\Auth\LoginChallenger;
use Rivet\Data\Models\Auth\User;

/**
 * Asks for the second factor at login (config/two_factor.php).
 */
class TwoFactorLoginChallenger implements LoginChallenger
{
    public function __construct(private readonly TwoFactorService $service) {}

    public function challenge(User $user, Request $request): ?JsonResponse
    {
        if (! config('two_factor.enabled') || $this->service->isExempt($user)) {
            return null;
        }

        $methods = $user->confirmedTwoFactorMethods()->pluck('method')->all();

        if (! empty($methods)) {
            if ($user->twoFactorRecoveryCodes()->exists()) {
                $methods[] = 'recovery';
            }

            return $this->pendingResponse($user, 'verify', $methods);
        }

        return config('two_factor.force_enrollment')
            ? $this->pendingResponse($user, 'enroll', config('two_factor.available_methods'))
            : null;
    }

    /**
     * @param  string[]  $methods  The methods the user can choose from
     */
    private function pendingResponse(User $user, string $intent, array $methods): JsonResponse
    {
        return new ResponseService([
            'pending_token' => $this->service->issuePendingToken($user, $intent),
            'intent' => $intent,
            'methods' => $methods,
        ])->format();
    }
}
