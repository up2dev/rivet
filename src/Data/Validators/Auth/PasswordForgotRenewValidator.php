<?php

namespace Rivet\Data\Validators\Auth;

use Rivet\Data\Validators\Validator;

class PasswordForgotRenewValidator extends Validator
{
    protected $rules = [
        'password' => ['required', 'string', 'confirmed'],
    ];
}
