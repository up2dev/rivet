<?php

namespace Rivet\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Rivet\Contracts\Auth\Factor;
use Rivet\Data\Models\Auth\User;
use Rivet\Http\Controllers\BaseController;
use Rivet\Mail\BaseMail;
use Rivet\Services\AccessTokenService;
use Rivet\Services\TwoFactorService;

/**
 * Two-factor enrollment and verification, for a logged-in user (Sanctum) or
 * for a login in progress ('pending_token' in the body).
 */
class TwoFactorController extends BaseController
{
    public function __construct(
        private readonly TwoFactorService $service,
        private readonly AccessTokenService $access_tokens
    ) {
        parent::__construct();
    }

    /**
     * POST /auth/2fa/{method}/setup - create an unconfirmed method.
     */
    public function setup(string $method, Request $request): JsonResponse
    {
        $factor = $this->factor($method);

        if (is_null($factor) || ! in_array($method, config('two_factor.available_methods'), true)) {
            return $this->respond(trans('rivet::two_factor.unknown_method'), 404);
        }

        $user = $this->targetUser($request);

        if (is_null($user)) {
            return $this->unauthorized();
        }

        if ($user->hasTwoFactorMethod($method)) {
            return $this->respond(trans('rivet::two_factor.already_confirmed'), 400);
        }

        return $this->respond($factor->setup($user->twoFactorMethods()->updateOrCreate(
            ['method' => $method], ['secret' => null, 'confirmed_at' => null]
        )));
    }

    /**
     * POST /auth/2fa/{method}/confirm - the user's first method also returns
     * the recovery codes; a forced enrollment completes the login.
     */
    public function confirm(string $method, Request $request): JsonResponse
    {
        $user = $this->targetUser($request);

        if (is_null($user)) {
            return $this->unauthorized();
        }

        $pending = $user->twoFactorMethods()
            ->where('method', $method)->whereNull('confirmed_at')->first();

        if (is_null($pending) || ! $this->factor($method)?->verify($pending, $request->all())) {
            return $this->invalidCode($request);
        }

        $pending->update(['confirmed_at' => now()]);

        $codes = $user->twoFactorRecoveryCodes()->exists()
            ? null
            : $this->service->generateRecoveryCodes($user);

        if ($request->attributes->get('two_factor_pending_intent') !== 'enroll') {
            return $this->respond([
                'message' => trans('rivet::two_factor.confirmed'),
                'recovery_codes' => $codes,
            ]);
        }

        $this->service->invalidatePendingToken(
            $request->attributes->get('two_factor_pending_token')
        );

        return $this->respond([
            ...$this->access_tokens->issue($user, $request),
            'recovery_codes' => $codes,
        ]);
    }

    /**
     * POST /auth/2fa/{method}/challenge - to log in or to finish an enrollment.
     */
    public function challenge(string $method, Request $request): JsonResponse
    {
        $user = $this->targetUser($request, allow_verify: true);
        $is_login = $request->attributes->get('two_factor_pending_intent') === 'verify';

        if (is_null($user)) {
            return $this->unauthorized();
        }

        $enrolled = $user->twoFactorMethods()
            ->where('method', $method)
            ->when($is_login, fn ($query) => $query->whereNotNull('confirmed_at'))
            ->first();
        $factor = $this->factor($method);

        if (is_null($enrolled) || is_null($factor)) {
            return $this->respond(trans('rivet::two_factor.unknown_method'), 404);
        }

        return $this->respond($factor->challenge($enrolled));
    }

    /**
     * POST /auth/2fa/verify - complete a login with a code.
     */
    public function verify(Request $request): JsonResponse
    {
        $user = $request->attributes->get('two_factor_pending_user');

        if (
            is_null($user) ||
            $request->attributes->get('two_factor_pending_intent') !== 'verify'
        ) {
            return $this->unauthorized();
        }

        $method = (string) $request->input('method');

        if (! $this->isValidAnswer($user, $method, $request->all())) {
            return $this->invalidCode($request);
        }

        if ($method === 'recovery') {
            $this->sendRecoveryUsedAlert($user);
        }

        $this->service->invalidatePendingToken($request->input('pending_token'));

        return $this->respond($this->access_tokens->issue($user, $request));
    }

    /**
     * POST /auth/2fa/recovery-codes - replace the recovery codes. Asks for the
     * password: a stolen session is not enough.
     */
    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check((string) $request->input('password'), $user->password)) {
            return $this->respond(trans('rivet::two_factor.invalid_password'), 400);
        }

        if (! $user->hasTwoFactorMethod()) {
            return $this->respond(trans('rivet::two_factor.no_method'), 422);
        }

        return $this->respond([
            'recovery_codes' => $this->service->generateRecoveryCodes($user),
        ]);
    }

    /**
     * GET /auth/2fa/methods
     */
    public function methods(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->respond([
            'available' => config('two_factor.available_methods'),
            'enabled' => $user->confirmedTwoFactorMethods()->pluck('method')->all(),
            'recovery_codes_remaining' => $user->twoFactorRecoveryCodes()->count(),
        ]);
    }

    /**
     * DELETE /auth/2fa/{method}
     */
    public function disable(string $method, Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $this->service->canDisable($user, $method)) {
            return $this->respond(trans('rivet::two_factor.last_method'), 422);
        }

        $user->twoFactorMethods()->where('method', $method)->delete();

        if (! $user->hasTwoFactorMethod()) {
            $user->twoFactorRecoveryCodes()->delete();
        }

        return $this->respond(trans('rivet::two_factor.disabled'));
    }

    private function factor(string $method): ?Factor
    {
        $class = config('two_factor.factors')[$method] ?? null;

        return $class ? app($class) : null;
    }

    private function isValidAnswer(User $user, string $method, array $input): bool
    {
        if ($method === 'recovery') {
            return $this->service->useRecoveryCode($user, (string) ($input['code'] ?? ''));
        }

        $confirmed = $user->confirmedTwoFactorMethods()->firstWhere('method', $method);

        return $confirmed && $this->factor($method)?->verify($confirmed, $input);
    }

    /**
     * The user enrolling: the one of the pending token or, without token, the
     * logged-in one.
     *
     * A 'verify' token only proves the password. Accepting it here would let
     * it enroll a new method and bypass the second factor.
     */
    private function targetUser(Request $request, bool $allow_verify = false): ?User
    {
        $pending_user = $request->attributes->get('two_factor_pending_user');

        // These routes skip 'rivet.auth': the guard has to be named.
        if (is_null($pending_user)) {
            return $request->user('sanctum');
        }

        $intents = $allow_verify ? ['enroll', 'verify'] : ['enroll'];

        return in_array($request->attributes->get('two_factor_pending_intent'), $intents)
            ? $pending_user
            : null;
    }

    private function sendRecoveryUsedAlert(User $user): void
    {
        Mail::send(new BaseMail('rivet::emails.auth.two_factor_recovery_used', [
            'remaining' => $user->twoFactorRecoveryCodes()->count(),
            'user' => $user,
            'to_addresses' => [['email' => $user->email, 'name' => $user->login]],
            'subject' => trans('rivet::mail.subject_two_factor_recovery_used'),
        ]));
    }

    /**
     * Wrong codes are counted on the pending token, which ends up destroyed.
     */
    private function invalidCode(Request $request): JsonResponse
    {
        if (is_string($request->input('pending_token'))) {
            $this->service->failPendingToken($request->input('pending_token'));
        }

        return $this->respond(trans('rivet::two_factor.invalid_code'), 400);
    }

    private function unauthorized(): JsonResponse
    {
        return $this->respond(trans('rivet::auth.failed'), 401);
    }
}
