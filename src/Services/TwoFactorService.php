<?php
/**
 * TwoFactorService class file
 *
 * PHP Version 8.1
 *
 * @category Service
 * @package  Rivet\Services
 * @license  https://opensource.org/licenses/MIT MIT License
 */
namespace Rivet\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Rivet\Data\Models\Auth\User;

/**
 * Two-factor authentication support: the TOTP algorithm (delegated to
 * pragmarx/google2fa), the pending-token mechanism used between
 * password validation and 2FA verification/enrollment, and the
 * exemption permission check.
 *
 * @category Service
 * @package  Rivet\Services
 * @license  https://opensource.org/licenses/MIT MIT License
 */
class TwoFactorService
{
    /**
     * Cache key prefix for a pending token's payload.
     *
     * @var string
     */
    private const CACHE_PREFIX = 'two_factor_pending:';

    /**
     * Generate a new TOTP secret.
     *
     * @return string
     */
    public function generateSecret(): string
    {
        return (new Google2FA())->generateSecretKey();
    }

    /**
     * Build the otpauth:// URI an authenticator app scans as a QR code.
     * Rendering the QR code image itself is left to the client - this
     * package returns the URI text only, never a service call to a
     * third party.
     *
     * @param User   $user   The enrolling user
     * @param string $secret The TOTP secret
     *
     * @return string
     */
    public function qrCodeUri(User $user, string $secret): string
    {
        return (new Google2FA())->getQRCodeUrl(
            config('two_factor.issuer'), $user->email, $secret
        );
    }

    /**
     * Verify a TOTP code against a secret.
     *
     * @param string $secret The TOTP secret
     * @param string    $code   The code submitted by the user
     * @param User|null $user   The user (enables the anti-replay check)
     *
     * @return bool
     */
    public function verifyTotp(string $secret, string $code, ?User $user = null): bool
    {
        $google2fa = new Google2FA();

        if (is_null($user)) {
            return $google2fa->verifyKey($secret, $code) !== false;
        }

        // Anti-replay: a code (time slice) already used by this user is refused.
        $key = "two_factor_totp_last:{$user->id}";
        $timestamp = $google2fa->verifyKeyNewer(
            $secret, $code, (int) Cache::get($key, 0)
        );

        if (!is_int($timestamp)) {
            return false;
        }

        Cache::put($key, $timestamp, now()->addMinutes(5));

        return true;
    }

    /**
     * Generate a numeric one-time code for the email method.
     *
     * @return string
     */
    public function generateEmailCode(): string
    {
        return (string) random_int(100000, 999999);
    }

    /**
     * Store an email code for later verification, replacing any
     * previous one for this user - only one active code at a time.
     *
     * @param User   $user The user
     * @param string $code The code just sent
     *
     * @return void
     */
    public function storeEmailCode(User $user, string $code): void
    {
        // Only a hash is kept in cache, never the code itself.
        Cache::put(
            "two_factor_email_code:{$user->id}", Hash::make($code),
            now()->addMinutes(config('two_factor.email_code_ttl'))
        );
    }

    /**
     * Verify an email code against the one last stored for this user,
     * invalidating it either way - a code is single-use.
     *
     * @param User   $user The user
     * @param string $code The code submitted by the user
     *
     * @return bool
     */
    public function verifyEmailCode(User $user, string $code): bool
    {
        $key = "two_factor_email_code:{$user->id}";
        $stored = Cache::get($key);
        Cache::forget($key);

        return is_string($stored) && $code !== '' && Hash::check($code, $stored);
    }

    /**
     * Whether the user is exempt from two-factor entirely (both the
     * verification step and the forced-enrollment requirement), via
     * config('two_factor.bypass_permission').
     *
     * @param User $user The user to check
     *
     * @return bool
     */
    public function isExempt(User $user): bool
    {
        $permission = config('two_factor.bypass_permission');
        $roles = array_filter((array) config('two_factor.bypass_roles', []));

        if (
            !empty($roles) &&
            $user->roles()->whereIn('uid', $roles)->exists()
        ) {
            return true;
        }

        if (empty($permission)) {
            return false;
        }

        return $user->roles()->whereHas(
            'permissions', fn ($q) => $q->where('uid', $permission)
        )->exists();
    }

    /**
     * Whether a user may remove this confirmed method (never the last one
     * when enrollment is forced).
     *
     * @param User   $user   The user
     * @param string $method The method to remove
     *
     * @return bool
     */
    public function canDisable(User $user, string $method): bool
    {
        if (
            !config('two_factor.enabled') ||
            !config('two_factor.force_enrollment') ||
            $this->isExempt($user)
        ) {
            return true;
        }

        return $user->twoFactorMethods()->whereNotNull('confirmed_at')
            ->where('method', '!=', $method)->exists();
    }

    /**
     * Issue a pending token, storing what it authorizes (which user,
     * and for what: completing verification of an already-enrolled
     * method, or completing enrollment itself).
     *
     * @param User   $user   The user this token is for
     * @param string $intent 'verify' or 'enroll'
     *
     * @return string
     */
    public function issuePendingToken(User $user, string $intent): string
    {
        $token = Str::random(64);

        Cache::put(
            self::CACHE_PREFIX.$token,
            [ 'user_id' => $user->id, 'intent' => $intent ],
            now()->addMinutes(config('two_factor.pending_token_ttl'))
        );

        return $token;
    }

    /**
     * Resolve a pending token into its stored payload, or null if it
     * doesn't exist or has expired.
     *
     * @param string $token The pending token
     *
     * @return array{user_id: int, intent: string}|null
     */
    public function resolvePendingToken(string $token): ?array
    {
        return Cache::get(self::CACHE_PREFIX.$token);
    }

    /**
     * Invalidate a pending token - called once it has been consumed
     * (successful verification/enrollment), so it cannot be reused.
     *
     * @param string $token The pending token
     *
     * @return void
     */
    public function invalidatePendingToken(string $token): void
    {
        Cache::forget(self::CACHE_PREFIX.$token);
        Cache::forget(self::CACHE_PREFIX.'attempts:'.$token);
    }

    /**
     * Count a wrong code on a pending token; the token is destroyed once
     * 'two_factor.max_attempts' is reached.
     *
     * @param string $token The pending token
     *
     * @return bool Whether the pending token is still usable
     */
    public function failPendingToken(string $token): bool
    {
        $key = self::CACHE_PREFIX.'attempts:'.$token;
        $attempts = (int) Cache::get($key, 0) + 1;

        if ($attempts >= (int) config('two_factor.max_attempts', 5)) {
            $this->invalidatePendingToken($token);

            return false;
        }

        Cache::put(
            $key, $attempts,
            now()->addMinutes(config('two_factor.pending_token_ttl'))
        );

        return true;
    }

    /**
     * Issue a real Sanctum token for a user who has just completed
     * two-factor verification/enrollment - the same token shape
     * AuthController::login() produces on a direct (no 2FA) login, so
     * a client sees no difference in the final response either way.
     *
     * @param User    $user    The user to issue a token for
     * @param Request $request The current request (for the user-agent)
     *
     * @return array
     */
    public function issueToken(User $user, Request $request): array
    {
        return app(AccessTokenService::class)->issue($user, $request);
    }

    /**
     * Replace the user's recovery codes with a new set. The plain codes
     * are returned once and never stored.
     *
     * @param User $user The user to generate codes for
     *
     * @return array<int, string>
     */
    public function generateRecoveryCodes(User $user): array
    {
        $codes = [];

        for ($i = 0; $i < (int) config('two_factor.recovery_codes', 10); $i++) {
            $raw = Str::lower(Str::random(10));
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5);
        }

        $user->twoFactorRecoveryCodes()->delete();
        $user->twoFactorRecoveryCodes()->createMany(array_map(
            fn ($code) => [ 'code_hash' => $this->_hashRecoveryCode($code) ],
            $codes
        ));

        return $codes;
    }

    /**
     * Consume a recovery code. The delete is the check, so a code can
     * only be used once, even under concurrent requests.
     *
     * @param User   $user The user submitting the code
     * @param string $code The submitted code
     *
     * @return bool
     */
    public function useRecoveryCode(User $user, string $code): bool
    {
        if (trim($code) === '') {
            return false;
        }

        return $user->twoFactorRecoveryCodes()
            ->where('code_hash', $this->_hashRecoveryCode($code))
            ->delete() === 1;
    }

    /**
     * Remove every two-factor method and recovery code of a user, and
     * close their sessions. Next login follows the enrollment rules.
     *
     * @param User $user The user to reset
     *
     * @return void
     */
    public function reset(User $user): void
    {
        $user->twoFactorMethods()->delete();
        $user->twoFactorRecoveryCodes()->delete();
        $user->tokens()->delete();
    }

    /**
     * Hash a recovery code, ignoring case, spaces and dashes.
     *
     * @param string $code The plain code
     *
     * @return string
     */
    private function _hashRecoveryCode(string $code): string
    {
        return hash('sha256', Str::lower(preg_replace('/[\s-]/', '', $code)));
    }
}
