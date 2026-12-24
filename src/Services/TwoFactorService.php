<?php

namespace Rivet\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Rivet\Data\Models\Auth\User;

/**
 * Codes (TOTP, email, recovery) and pending tokens of the two-factor
 * authentication. Everything temporary lives in the default cache store.
 */
class TwoFactorService
{
    private const CACHE_PREFIX = 'two_factor_pending:';

    public function generateSecret(): string
    {
        return new Google2FA()->generateSecretKey();
    }

    /**
     * The otpauth:// URI to display as a QR code.
     */
    public function qrCodeUri(User $user, string $secret): string
    {
        $uri = new Google2FA()->getQRCodeUrl(
            config('two_factor.issuer'), $user->email, $secret
        );
        $logo = config('two_factor.logo');

        return $logo ? $uri.'&image='.rawurlencode($logo) : $uri;
    }

    /**
     * Check a TOTP code. With a user, a code is accepted only once.
     */
    public function verifyTotp(string $secret, string $code, ?User $user = null): bool
    {
        $timestamp = new Google2FA()->verifyKeyNewer($secret, $code, 0);

        if (! is_int($timestamp)) {
            return false;
        }

        return is_null($user) || Cache::add(
            "two_factor_totp_used:{$user->id}:{$timestamp}", true, now()->addMinutes(5)
        );
    }

    public function generateEmailCode(): string
    {
        return (string) random_int(100000, 999999);
    }

    /**
     * Keep the hash of the last code sent to the user.
     */
    public function storeEmailCode(User $user, string $code): void
    {
        Cache::put(
            "two_factor_email_code:{$user->id}",
            Hash::make($code),
            now()->addMinutes((int) config('two_factor.email_code_ttl'))
        );
    }

    /**
     * Check the last code sent, forgotten whether it matches or not.
     */
    public function verifyEmailCode(User $user, string $code): bool
    {
        $hash = Cache::pull("two_factor_email_code:{$user->id}");

        return is_string($hash) && Hash::check($code, $hash);
    }

    /**
     * Whether a role of the user bypasses two-factor authentication.
     */
    public function isExempt(User $user): bool
    {
        $roles = config('two_factor.bypass_roles');
        $permission = config('two_factor.bypass_permission');

        return $user->roles()->whereIn('uid', $roles)->exists() || (
            ! empty($permission) &&
            $user->roles()->whereRelation('permissions', 'uid', $permission)->exists()
        );
    }

    /**
     * The last confirmed method cannot be removed when enrollment is forced.
     */
    public function canDisable(User $user, string $method): bool
    {
        return ! config('two_factor.enabled')
            || ! config('two_factor.force_enrollment')
            || $this->isExempt($user)
            || $user->confirmedTwoFactorMethods()->where('method', '!=', $method)->exists();
    }

    /**
     * Issue the token standing for the user between the password and the code.
     *
     * @param  string  $intent  'verify' (a confirmed method) or 'enroll' (a new one)
     */
    public function issuePendingToken(User $user, string $intent): string
    {
        $token = Str::random(64);

        Cache::put(
            self::CACHE_PREFIX.$token,
            ['user_id' => $user->id, 'intent' => $intent, 'password' => hash('sha256', (string) $user->password)],
            $this->pendingTokenExpiry()
        );

        return $token;
    }

    /**
     * @return array{user_id: int, intent: string, password: string}|null Null if unknown or expired
     */
    public function resolvePendingToken(string $token): ?array
    {
        return Cache::get(self::CACHE_PREFIX.$token);
    }

    /**
     * The user of a pending token, null once the token no longer stands for the
     * login: inactive user, new password, or first method already confirmed.
     *
     * @param  array{user_id: int, intent: string, password: string}  $payload
     */
    public function pendingUser(array $payload): ?User
    {
        $user = config('crud.user_model')::find($payload['user_id']);

        return $user?->is_active
            && hash('sha256', (string) $user->password) === $payload['password']
            && ! ($payload['intent'] === 'enroll' && $user->hasTwoFactorMethod())
            ? $user
            : null;
    }

    public function invalidatePendingToken(string $token): void
    {
        Cache::forget(self::CACHE_PREFIX.$token);
        Cache::forget($this->attemptsKey($token));
    }

    /**
     * Count a wrong code: the token is destroyed after 'two_factor.max_attempts'.
     *
     * @return bool Whether the token is still usable
     */
    public function failPendingToken(string $token): bool
    {
        Cache::add($this->attemptsKey($token), 0, $this->pendingTokenExpiry());

        if (Cache::increment($this->attemptsKey($token)) < (int) config('two_factor.max_attempts')) {
            return true;
        }

        $this->invalidatePendingToken($token);

        return false;
    }

    /**
     * Replace the recovery codes. Only their hash is stored: they cannot be
     * read again.
     *
     * @return string[]
     */
    public function generateRecoveryCodes(User $user): array
    {
        $codes = array_map(
            fn () => Str::lower(Str::random(5).'-'.Str::random(5)),
            range(1, (int) config('two_factor.recovery_codes'))
        );

        $user->twoFactorRecoveryCodes()->delete();
        $user->twoFactorRecoveryCodes()->createMany(array_map(
            fn (string $code) => ['code_hash' => $this->hashRecoveryCode($code)], $codes
        ));

        return $codes;
    }

    /**
     * Consume a recovery code. The deletion is the check: two simultaneous
     * requests cannot both succeed.
     */
    public function useRecoveryCode(User $user, string $code): bool
    {
        return $user->twoFactorRecoveryCodes()
            ->where('code_hash', $this->hashRecoveryCode($code))
            ->delete() === 1;
    }

    /**
     * Remove the methods and recovery codes of a user, and close their sessions.
     */
    public function reset(User $user): void
    {
        $user->twoFactorMethods()->delete();
        $user->twoFactorRecoveryCodes()->delete();
        $user->tokens()->delete();
    }

    /**
     * Case, spaces and dashes are ignored.
     */
    private function hashRecoveryCode(string $code): string
    {
        return hash('sha256', Str::lower(preg_replace('/[\s-]/', '', $code)));
    }

    private function attemptsKey(string $token): string
    {
        return self::CACHE_PREFIX."attempts:{$token}";
    }

    private function pendingTokenExpiry(): \DateTimeInterface
    {
        return now()->addMinutes((int) config('two_factor.pending_token_ttl'));
    }
}
