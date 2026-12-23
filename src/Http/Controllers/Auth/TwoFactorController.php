<?php

namespace Rivet\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Rivet\Data\Models\Auth\TwoFactorMethod;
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
     * POST /auth/2fa/totp/setup - create an unconfirmed TOTP secret.
     */
    public function setup(Request $request): JsonResponse
    {
        return $this->enroll($request, 'totp', function (User $user) {
            $secret = $this->service->generateSecret();
            $this->storeMethod($user, 'totp', $secret);

            return [
                'secret' => $secret,
                'qr_uri' => $this->service->qrCodeUri($user, $secret),
            ];
        });
    }

    /**
     * POST /auth/2fa/totp/confirm
     */
    public function confirmTotp(Request $request): JsonResponse
    {
        return $this->confirm($request, 'totp', fn (User $user, TwoFactorMethod $method, string $code) => $this->service->verifyTotp($method->secret, $code, $user));
    }

    /**
     * POST /auth/2fa/email/enable - create an unconfirmed email method and
     * send the first code.
     */
    public function enableEmail(Request $request): JsonResponse
    {
        return $this->enroll($request, 'email', function (User $user) {
            $this->storeMethod($user, 'email');
            $this->sendEmailCode($user);

            return trans('rivet::two_factor.code_sent');
        });
    }

    /**
     * POST /auth/2fa/email/confirm
     */
    public function confirmEmail(Request $request): JsonResponse
    {
        return $this->confirm($request, 'email', fn (User $user, TwoFactorMethod $method, string $code) => $this->service->verifyEmailCode($user, $code));
    }

    /**
     * POST /auth/2fa/email/request-code - send a new code, to log in or to
     * finish an enrollment.
     */
    public function requestEmailCode(Request $request): JsonResponse
    {
        $user = $this->targetUser($request, allow_verify: true);
        $is_login = $request->attributes->get('two_factor_pending_intent') === 'verify';

        if (is_null($user) || ($is_login && ! $user->hasTwoFactorMethod('email'))) {
            return $this->unauthorized();
        }

        $this->sendEmailCode($user);

        return $this->respond(trans('rivet::two_factor.code_sent'));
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

        if (! $this->isValidCode($user, $method, (string) $request->input('code'))) {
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

    /**
     * Start the enrollment of a method offered by the project.
     *
     * @param  callable(User): mixed  $start  Returns the response body
     */
    private function enroll(Request $request, string $method, callable $start): JsonResponse
    {
        if (! in_array($method, config('two_factor.available_methods'), true)) {
            return $this->respond(trans('rivet::two_factor.unknown_method'), 404);
        }

        $user = $this->targetUser($request);

        if (is_null($user)) {
            return $this->unauthorized();
        }

        if ($user->hasTwoFactorMethod($method)) {
            return $this->respond(trans('rivet::two_factor.already_confirmed'), 400);
        }

        return $this->respond($start($user));
    }

    /**
     * Confirm a method with a first code. The user's first method also returns
     * the recovery codes; a forced enrollment completes the login.
     *
     * @param  callable(User, TwoFactorMethod, string): bool  $is_valid
     */
    private function confirm(Request $request, string $name, callable $is_valid): JsonResponse
    {
        $user = $this->targetUser($request);

        if (is_null($user)) {
            return $this->unauthorized();
        }

        $method = $user->twoFactorMethods()
            ->where('method', $name)->whereNull('confirmed_at')->first();

        if (is_null($method) || ! $is_valid($user, $method, (string) $request->input('code'))) {
            return $this->invalidCode($request);
        }

        $method->update(['confirmed_at' => now()]);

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

    private function storeMethod(User $user, string $method, ?string $secret = null): void
    {
        $user->twoFactorMethods()->updateOrCreate(
            ['method' => $method], ['secret' => $secret, 'confirmed_at' => null]
        );
    }

    private function isValidCode(User $user, string $method, string $code): bool
    {
        if ($method === 'recovery') {
            return $this->service->useRecoveryCode($user, $code);
        }

        $confirmed = $user->confirmedTwoFactorMethods()->firstWhere('method', $method);

        return match ($confirmed?->method) {
            'totp' => $this->service->verifyTotp($confirmed->secret, $code, $user),
            'email' => $this->service->verifyEmailCode($user, $code),
            default => false,
        };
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

    private function sendEmailCode(User $user): void
    {
        $code = $this->service->generateEmailCode();
        $this->service->storeEmailCode($user, $code);

        $this->sendMail($user, 'two_factor_code', ['code' => $code]);
    }

    private function sendRecoveryUsedAlert(User $user): void
    {
        $this->sendMail($user, 'two_factor_recovery_used', [
            'remaining' => $user->twoFactorRecoveryCodes()->count(),
        ]);
    }

    private function sendMail(User $user, string $template, array $data): void
    {
        Mail::send(new BaseMail("rivet::emails.auth.{$template}", [
            ...$data,
            'user' => $user,
            'to_addresses' => [['email' => $user->email, 'name' => $user->login]],
            'subject' => trans("rivet::mail.subject_{$template}"),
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
