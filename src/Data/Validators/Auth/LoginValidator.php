<?php

namespace Rivet\Data\Validators\Auth;

use Rivet\Data\Validators\Validator;

class LoginValidator extends Validator
{
    protected $rules = [
        'email' => ['required', 'email'],
    ];
}
