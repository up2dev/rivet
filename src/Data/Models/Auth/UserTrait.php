<?php

namespace Rivet\Data\Models\Auth;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Rivet\Data\Models\Token;
use Rivet\Mail\BaseMail;
use Rivet\Support\FrontendUrl;

/**
 * Email verification and password links of the users.
 */
trait UserTrait
{
    protected static function bootUserTrait(): void
    {
        static::saving(fn (User $user) => $user->prepareEmailVerification());

        static::saved(function (User $user) {
            $user->sendVerificationMails();
            $user->sendPasswordMails();
        });

        static::forceDeleted(fn (User $user) => $user->pwdTokens()->delete());
    }

    /**
     * Create a password link, replacing the previous one of the same purpose.
     *
     * @param  string  $purpose  Token::PURPOSE_PWD_CREATE or Token::PURPOSE_PWD_FORGOT
     * @return array{string, Carbon} The plain token and its expiry date
     */
    public function issuePasswordToken(string $purpose): array
    {
        $token = Token::generateTokenString();
        $expires_at = now()->addMinutes((int) config('auth.pwd_token_validity'));

        $this->pwdTokens()->forPurpose($purpose)->delete();
        $this->pwdTokens()->create([
            'purpose' => $purpose,
            'name' => "{$purpose}-".now()->getTimestamp(),
            'token' => $token,
            'expires_at' => $expires_at,
        ]);

        return [$token, $expires_at];
    }

    public function revokePasswordTokens(): void
    {
        $this->pwdTokens()->forPurpose(Token::PASSWORD_PURPOSES)->delete();
    }

    /**
     * A new or changed address gets a token, emailed once the user is saved.
     */
    private function prepareEmailVerification(): void
    {
        if (! config('mail.is_mail_checked')) {
            $this->email_verified_at ??= now();
            $this->email_token = null;
        } elseif ($this->isDirty('email_verified_at') && ! is_null($this->email_verified_at)) {
            $this->email_token = null;
        } elseif ($this->exists && $this->isDirty('email') && is_null($this->deleted_at)) {
            $this->email_token = User::emailTokenize();
            $this->email_verified_at = config('auth.is_mail_relocked')
                ? null
                : $this->email_verified_at;
        } elseif (is_null($this->email_verified_at)) {
            $this->email_token ??= User::emailTokenize();
        }
    }

    private function sendVerificationMails(): void
    {
        if (is_null($this->email) || ! config('mail.is_mail_checked')) {
            return;
        }

        if (! is_null($this->email_token) && $this->isDirty('email_token')) {
            $this->sendMail('user.validate', 'user_validate', [
                'url' => FrontendUrl::build('verify-email', $this->email_token),
            ]);
        }

        if ($this->isUpdated('email_verified_at')) {
            $this->sendMail('user.email', 'user_validates');
        }
    }

    private function sendPasswordMails(): void
    {
        if (is_null($this->email)) {
            return;
        }

        // A single link at a time, however often the user is saved.
        if (
            config('mail.is_forcing_password_creation') &&
            is_null($this->password) &&
            is_null($this->deleted_at) &&
            $this->is_active &&
            ! $this->pwdTokens()->forPurpose(Token::PURPOSE_PWD_CREATE)->valid()->exists()
        ) {
            [$token, $expires_at] = $this->issuePasswordToken(Token::PURPOSE_PWD_CREATE);

            $this->sendMail('auth.password', 'auth_password', [
                'token' => $token,
                'token_expires_at' => $expires_at,
                'url' => FrontendUrl::build('password', $token),
            ]);
        }

        if (config('mail.is_confirming_password') && $this->isUpdated('password')) {
            $this->sendMail('user.password', 'user_password');
        }
    }

    /**
     * Whether an existing user just received a new value for this attribute.
     */
    private function isUpdated(string $attribute): bool
    {
        return ! is_null($this->getOriginal('id'))
            && $this->isDirty($attribute)
            && ! is_null($this->$attribute);
    }

    private function sendMail(string $view, string $subject, array $data = []): void
    {
        Mail::send(new BaseMail("rivet::emails.{$view}", [
            ...$data,
            'user' => $this,
            'subject' => trans("rivet::mail.subject_{$subject}"),
        ]));
    }
}
