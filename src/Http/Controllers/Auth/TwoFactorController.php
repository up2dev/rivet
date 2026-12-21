<?php
/**
 * TwoFactorController class file
 *
 * PHP Version 8.1
 *
 * @category Controller
 * @package  Rivet\Http\Controllers\Auth
 * @license  https://opensource.org/licenses/MIT MIT License
 */
namespace Rivet\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Rivet\Data\Models\Auth\TwoFactorMethod;
use Rivet\Data\Models\Auth\User;
use Rivet\Http\Controllers\BaseController;
use Rivet\Mail\BaseMail;
use Rivet\Services\TwoFactorService;

/**
 * Enrollment and verification for Rivet's native two-factor
 * authentication. Reachable two ways depending on the action: a
 * normally-authenticated user managing their own settings ('rivet.auth:
 * sanctum'), or a user mid-login carrying a pending token issued by
 * TwoFactorLoginChallenger (see ResolvePendingTwoFactorToken) - see
 * _targetUser() for how the two are reconciled.
 *
 * @category Controller
 * @package  Rivet\Http\Controllers\Auth
 * @license  https://opensource.org/licenses/MIT MIT License
 */
class TwoFactorController extends BaseController
{
    /**
     * The two-factor service.
     *
     * @var TwoFactorService
     */
    private TwoFactorService $service;

    /**
     * @param TwoFactorService $service The two-factor service
     */
    public function __construct(TwoFactorService $service)
    {
        parent::__construct();

        $this->service = $service;
    }

    /**
     * POST /auth/2fa/totp/setup - generate a new TOTP secret and its
     * QR code URI. Does not confirm the method yet: a fresh,
     * unconfirmed row is created (or overwritten if one already
     * existed unconfirmed), pending a code submitted to confirm().
     *
     * @param Request $request The request
     *
     * @return JsonResponse
     */
    public function setup(Request $request): JsonResponse
    {
        if (!$this->_methodAvailable('totp')) {
            $this->setResponse(trans('rivet::two_factor.unknown_method'), 404);

            return $this->response->format();
        }

        $user = $this->_targetUser($request);

        if (is_null($user)) {
            return $this->_unauthorized();
        }

        if ($this->_hasConfirmed($user, 'totp')) {
            $this->setResponse(trans('rivet::two_factor.already_confirmed'), 400);

            return $this->response->format();
        }

        $secret = $this->service->generateSecret();

        TwoFactorMethod::updateOrCreate(
            [ 'user_id' => $user->id, 'method' => 'totp' ],
            [ 'secret' => $secret, 'confirmed_at' => null ]
        );

        $this->setResponse([
            'secret'   => $secret,
            'qr_uri'   => $this->service->qrCodeUri($user, $secret)
        ]);

        return $this->response->format();
    }

    /**
     * POST /auth/2fa/totp/confirm - confirm a pending TOTP enrollment
     * with a code. If reached with a pending-enroll token (forced
     * enrollment at login), this also completes login: a real Sanctum
     * token is issued in the same response.
     *
     * @param Request $request The request
     *
     * @return JsonResponse
     */
    public function confirmTotp(Request $request): JsonResponse
    {
        $user = $this->_targetUser($request);

        if (is_null($user)) {
            return $this->_unauthorized();
        }

        $method = $user->twoFactorMethods()
            ->where('method', 'totp')->whereNull('confirmed_at')->first();

        if (is_null($method) || !$this->service->verifyTotp(
            $method->secret, (string) $request->input('code'), $user
        )) {
            return $this->_invalidCode($request);
        }

        $method->confirmed_at = now();
        $method->save();

        return $this->_completeIfEnrolling($request, $user);
    }

    /**
     * POST /auth/2fa/email/enable - create a pending email method and
     * send the first code.
     *
     * @param Request $request The request
     *
     * @return JsonResponse
     */
    public function enableEmail(Request $request): JsonResponse
    {
        if (!$this->_methodAvailable('email')) {
            $this->setResponse(trans('rivet::two_factor.unknown_method'), 404);

            return $this->response->format();
        }

        $user = $this->_targetUser($request);

        if (is_null($user)) {
            return $this->_unauthorized();
        }

        if ($this->_hasConfirmed($user, 'email')) {
            $this->setResponse(trans('rivet::two_factor.already_confirmed'), 400);

            return $this->response->format();
        }

        TwoFactorMethod::updateOrCreate(
            [ 'user_id' => $user->id, 'method' => 'email' ],
            [ 'secret' => null, 'confirmed_at' => null ]
        );

        $this->_sendEmailCode($user);

        $this->setResponse(trans('rivet::two_factor.code_sent'));

        return $this->response->format();
    }

    /**
     * POST /auth/2fa/email/confirm - confirm a pending email
     * enrollment with the code just sent. Same completion behaviour
     * as confirmTotp() when reached via a pending-enroll token.
     *
     * @param Request $request The request
     *
     * @return JsonResponse
     */
    public function confirmEmail(Request $request): JsonResponse
    {
        $user = $this->_targetUser($request);

        if (is_null($user)) {
            return $this->_unauthorized();
        }

        $method = $user->twoFactorMethods()
            ->where('method', 'email')->whereNull('confirmed_at')->first();

        if (
            is_null($method) ||
            !$this->service->verifyEmailCode($user, (string) $request->input('code'))
        ) {
            return $this->_invalidCode($request);
        }

        $method->confirmed_at = now();
        $method->save();

        return $this->_completeIfEnrolling($request, $user);
    }

    /**
     * POST /auth/2fa/email/request-code - (re)send a code for an
     * already-confirmed email method, for use during login
     * verification (a pending 'verify' token) - or as a resend during
     * enrollment, if the first email didn't arrive.
     *
     * @param Request $request The request
     *
     * @return JsonResponse
     */
    public function requestEmailCode(Request $request): JsonResponse
    {
        $user = $this->_targetUser($request, true);

        if (is_null($user)) {
            return $this->_unauthorized();
        }

        if (
            $request->attributes->get('two_factor_pending_intent') === 'verify' &&
            !$this->_hasConfirmed($user, 'email')
        ) {
            return $this->_unauthorized();
        }

        $this->_sendEmailCode($user);

        $this->setResponse(trans('rivet::two_factor.code_sent'));

        return $this->response->format();
    }

    /**
     * POST /auth/2fa/verify - verify a code against an already-
     * confirmed method, completing a login that was gated behind a
     * pending 'verify' token.
     *
     * @param Request $request The request
     *
     * @return JsonResponse
     */
    public function verify(Request $request): JsonResponse
    {
        $payload = $this->service->resolvePendingToken(
            (string) $request->input('pending_token')
        );

        if (is_null($payload) || $payload['intent'] !== 'verify') {
            return $this->_unauthorized();
        }

        $user_model = config('crud.user_model');
        $user = $user_model::find($payload['user_id']);
        $method = (string) $request->input('method');
        $code = (string) $request->input('code');

        if (
            is_null($user) ||
            ($method !== 'recovery' && !$this->_hasConfirmed($user, $method))
        ) {
            return $this->_invalidCode($request);
        }

        $valid = match ($method) {
            'totp'     => $this->service->verifyTotp(
                $user->twoFactorMethods()->where('method', 'totp')->first()->secret,
                $code, $user
            ),
            'email'    => $this->service->verifyEmailCode($user, $code),
            'recovery' => $this->service->useRecoveryCode($user, $code),
            default    => false
        };

        if (!$valid) {
            return $this->_invalidCode($request);
        }

        if ($method === 'recovery') {
            $this->_sendRecoveryUsedAlert($user);
        }

        $this->service->invalidatePendingToken($request->input('pending_token'));
        $this->setResponse($this->service->issueToken($user, $request));

        return $this->response->format();
    }

    /**
     * POST /auth/2fa/recovery-codes - replace the user's recovery codes
     * with a new set. Requires full authentication and the password, so
     * a stolen session token alone cannot obtain new codes.
     *
     * @param Request $request The request
     *
     * @return JsonResponse
     */
    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!Hash::check((string) $request->input('password'), $user->password)) {
            $this->setResponse(trans('rivet::two_factor.invalid_password'), 400);

            return $this->response->format();
        }

        if (!$user->twoFactorMethods()->whereNotNull('confirmed_at')->exists()) {
            $this->setResponse(trans('rivet::two_factor.no_method'), 422);

            return $this->response->format();
        }

        $this->setResponse([
            'recovery_codes' => $this->service->generateRecoveryCodes($user)
        ]);

        return $this->response->format();
    }

    /**
     * GET /auth/2fa/methods - what a "manage my 2FA" settings screen
     * needs: which methods this project offers, and which of those this
     * user has actually confirmed. Requires full normal authentication,
     * same as disable() - a settings screen only makes sense for an
     * already-logged-in user, never mid-login behind a pending token.
     *
     * @param Request $request The request
     *
     * @return JsonResponse
     */
    public function methods(Request $request): JsonResponse
    {
        $this->setResponse([
            'available' => config('two_factor.available_methods'),
            'enabled'   => $request->user()->twoFactorMethods()
                ->whereNotNull('confirmed_at')->pluck('method')->all(),
            'recovery_codes_remaining' => $request->user()
                ->twoFactorRecoveryCodes()->count()
        ]);

        return $this->response->format();
    }

    /**
     * DELETE /auth/2fa/{method} - disable an enrolled method. Requires
     * full normal authentication ('rivet.auth:sanctum') - never reachable
     * with a pending token, which would let a compromised pending
     * token disable a user's real protection.
     *
     * @param string  $method  The method to disable ('totp'/'email')
     * @param Request $request The request
     *
     * @return JsonResponse
     */
    public function disable(string $method, Request $request): JsonResponse
    {
        if (!$this->service->canDisable($request->user(), $method)) {
            $this->setResponse(trans('rivet::two_factor.last_method'), 422);

            return $this->response->format();
        }

        $user = $request->user();
        $user->twoFactorMethods()->where('method', $method)->delete();

        // Recovery codes only make sense while a method is active.
        if (!$user->twoFactorMethods()->whereNotNull('confirmed_at')->exists()) {
            $user->twoFactorRecoveryCodes()->delete();
        }

        $this->setResponse(trans('rivet::two_factor.disabled'));

        return $this->response->format();
    }

    /**
     * Resolve who an enrollment/confirmation action is for: a pending-
     * enroll token takes priority (set by ResolvePendingTwoFactorToken
     * when the request body carries one), falling back to the
     * normally-authenticated user (self-service enrollment from
     * account settings).
     *
     * A pending 'verify' token only proves the password: it is refused
     * unless $allow_verify is set, otherwise it could enroll a new
     * method and bypass the second factor.
     *
     * @param Request $request      The request
     * @param bool    $allow_verify Accept a pending 'verify' token
     *
     * @return User|null
     */
    private function _targetUser(Request $request, bool $allow_verify = false): ?User
    {
        if ($request->attributes->has('two_factor_pending_user')) {
            $intent = $request->attributes->get('two_factor_pending_intent');

            if ($intent === 'enroll' || ($allow_verify && $intent === 'verify')) {
                return $request->attributes->get('two_factor_pending_user');
            }

            return null;
        }

        // These routes deliberately run without 'rivet.auth:sanctum' (see the
        // class docblock), so nothing else has resolved a guard for this
        // request yet. $request->user() with no argument falls back to
        // config('auth.defaults.guard') - 'web' in a stock Laravel config,
        // never populated for a stateless API request - so the self-service
        // (already logged in) branch silently got a 401 no matter how
        // valid the Sanctum bearer token was. The guard must be named
        // explicitly here.
        return $request->user('sanctum');
    }

    /**
     * Whether a method is offered by this project - config-driven, not
     * per-user. Checked at the entry point of each enrollment method
     * (setup()/enableEmail()) so config('two_factor.available_methods')
     * is an actual restriction, not just what TwoFactorLoginChallenger
     * happens to advertise on an 'enroll' response.
     *
     * @param string $method The method name
     *
     * @return bool
     */
    private function _methodAvailable(string $method): bool
    {
        return in_array($method, config('two_factor.available_methods'), true);
    }

    /**
     * @param User   $user   The user
     * @param string $method The method name
     *
     * @return bool
     */
    private function _hasConfirmed(User $user, string $method): bool
    {
        return $user->twoFactorMethods()
            ->where('method', $method)->whereNotNull('confirmed_at')->exists();
    }

    /**
     * Generate, store, and email a fresh one-time code.
     *
     * @param User $user The recipient
     *
     * @return void
     */
    private function _sendEmailCode(User $user): void
    {
        $code = $this->service->generateEmailCode();
        $this->service->storeEmailCode($user, $code);

        Mail::send(new BaseMail('rivet::emails.auth.two_factor_code', [
            'user'         => $user,
            'code'         => $code,
            'to_addresses' => [ [ 'email' => $user->email, 'name' => $user->login ] ],
            'subject'      => trans('rivet::mail.subject_two_factor_code')
        ]));
    }

    /**
     * Warn the user that a recovery code has just been used.
     *
     * @param User $user The recipient
     *
     * @return void
     */
    private function _sendRecoveryUsedAlert(User $user): void
    {
        Mail::send(new BaseMail('rivet::emails.auth.two_factor_recovery_used', [
            'user'         => $user,
            'remaining'    => $user->twoFactorRecoveryCodes()->count(),
            'to_addresses' => [ [ 'email' => $user->email, 'name' => $user->login ] ],
            'subject'      => trans('rivet::mail.subject_two_factor_recovery_used')
        ]));
    }

    /**
     * After a method is confirmed: if this was reached via a
     * pending-enroll token, enrollment is now complete, so a real
     * Sanctum token is issued immediately - the whole point of forced
     * enrollment is that confirming a method IS the proof needed to
     * finish logging in. Self-service enrollment (already fully
     * authenticated) has nothing further to do.
     *
     * On the user's first confirmed method, recovery codes are generated
     * and returned once in 'recovery_codes' (null otherwise).
     *
     * @param Request $request The request
     * @param User    $user    The user who just confirmed a method
     *
     * @return JsonResponse
     */
    private function _completeIfEnrolling(Request $request, User $user): JsonResponse
    {
        $codes = $user->twoFactorRecoveryCodes()->exists()?
            null: $this->service->generateRecoveryCodes($user);

        if (
            $request->attributes->get('two_factor_pending_intent') === 'enroll'
        ) {
            $this->service->invalidatePendingToken(
                $request->attributes->get('two_factor_pending_token')
            );
            $this->setResponse(
                $this->service->issueToken($user, $request) +
                [ 'recovery_codes' => $codes ]
            );
        } else {
            $this->setResponse([
                'message'        => trans('rivet::two_factor.confirmed'),
                'recovery_codes' => $codes
            ]);
        }

        return $this->response->format();
    }

    /**
     * 400 "invalid code" response, counting the failure on the pending token.
     *
     * @param Request $request The request
     *
     * @return JsonResponse
     */
    private function _invalidCode(Request $request): JsonResponse
    {
        // Wrong codes burn the pending token (brute-force protection).
        $token = $request->input('pending_token');

        if (is_string($token) && $token !== '') {
            $this->service->failPendingToken($token);
        }

        $this->setResponse(trans('rivet::two_factor.invalid_code'), 400);

        return $this->response->format();
    }

    /**
     * 401 response.
     *
     * @return JsonResponse
     */
    private function _unauthorized(): JsonResponse
    {
        $this->setResponse(trans('rivet::auth.failed'), 401);

        return $this->response->format();
    }
}
