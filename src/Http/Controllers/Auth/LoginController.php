<?php

namespace Rivet\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Rivet\Http\Controllers\BaseController;
use Rivet\Mail\BaseMail;

class LoginController extends BaseController
{
    /**
     * POST /auth/user/login - email the logins linked to an address. The
     * answer is the same whether or not the address is known.
     */
    public function forgot(Request $request): JsonResponse
    {
        // User emails are stored in lower case.
        $email = Str::lower((string) $request->input('email'));
        $logins = config('crud.user_model')::where('email', $email)->pluck('login')->all();

        if (! empty($logins)) {
            Mail::send(new BaseMail('rivet::emails.user.logins', [
                'logins' => $logins,
                'to_addresses' => [['email' => $email, 'name' => $email]],
                'subject' => trans('rivet::mail.subject_user_logins'),
            ]));
        }

        return $this->respond(trans('rivet::user.logins_sent'));
    }
}
