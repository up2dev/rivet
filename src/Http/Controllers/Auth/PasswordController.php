<?php

namespace Rivet\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Rivet\Data\Models\Auth\User;
use Rivet\Data\Models\Token;
use Rivet\Http\Controllers\BaseController;
use Rivet\Mail\BaseMail;
use Rivet\Support\FrontendUrl;

class PasswordController extends BaseController
{
    /**
     * POST /auth/pwd/forgot - email a reset link. The answer is the same
     * whether or not the login exists.
     */
    public function forgot(Request $request): JsonResponse
    {
        $user = User::findByLogin((string) $request->input('login'));

        if ($user?->email && $user->is_active) {
            [$token, $expires_at] = $user->issuePasswordToken(Token::PURPOSE_PWD_FORGOT);

            Mail::send(new BaseMail('rivet::emails.auth.forgot', [
                'user' => $user,
                'token' => $token,
                'token_expires_at' => $expires_at,
                'url' => FrontendUrl::build('password', $token),
                'subject' => trans('rivet::mail.subject_auth_forgot'),
                'to_addresses' => [['email' => $user->email, 'name' => $user->login]],
            ]));
        }

        return $this->respond(trans('rivet::pwd.email'));
    }

    /**
     * POST /auth/pwd/{token} - set the password from an emailed link.
     */
    public function mailRenew(string $token, Request $request): JsonResponse
    {
        $user = Token::findValid($token, Token::PASSWORD_PURPOSES)?->tokenable;

        if (! $user instanceof User) {
            return $this->respond(trans('rivet::pwd.token'), 500);
        }

        $user->password = $request->input('password');
        $user->save();
        $user->revokePasswordTokens();

        if (config('auth.pwd_reset_revokes_sessions')) {
            $user->tokens()->delete();
        }

        return $this->respond(trans('rivet::pwd.renew'));
    }

    /**
     * POST /auth/pwd/renew - change the current user's password.
     */
    public function renew(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->password = $request->input('new_password');
        $user->save();
        $user->revokePasswordTokens();

        return $this->respond(trans('rivet::pwd.renew'));
    }
}
