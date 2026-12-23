<?php

namespace Rivet\Data\Validators\Auth;

use Rivet\Data\Validators\Validator;

class PasswordForgotValidator extends Validator
{
    protected $rules = [
        'login' => ['required', 'string'],
    ];
}
