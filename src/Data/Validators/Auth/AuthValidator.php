<?php

namespace Rivet\Data\Validators\Auth;

use Rivet\Data\Validators\Validator;

class AuthValidator extends Validator
{
    protected $rules = [
        'login' => ['required', 'string'],
        'password' => ['required'],
    ];
}
