<?php

namespace Rivet\Services\TwoFactor;

use Illuminate\Support\Facades\Mail;
use Rivet\Contracts\Auth\Factor;
use Rivet\Data\Models\Auth\TwoFactorMethod;
use Rivet\Mail\BaseMail;
use Rivet\Services\TwoFactorService;

class EmailFactor implements Factor
{
    public function __construct(private readonly TwoFactorService $service) {}

    public function setup(TwoFactorMethod $method): array
    {
        return $this->challenge($method);
    }

    public function challenge(TwoFactorMethod $method): array
    {
        $user = $method->user;
        $code = $this->service->generateEmailCode();
        $this->service->storeEmailCode($user, $code);

        Mail::send(new BaseMail('rivet::emails.auth.two_factor_code', [
            'code' => $code,
            'user' => $user,
            'to_addresses' => [['email' => $user->email, 'name' => $user->login]],
            'subject' => trans('rivet::mail.subject_two_factor_code'),
        ]));

        return ['message' => trans('rivet::two_factor.code_sent')];
    }

    public function verify(TwoFactorMethod $method, array $input): bool
    {
        return $this->service->verifyEmailCode($method->user, (string) ($input['code'] ?? ''));
    }
}
