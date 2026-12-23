<?php

namespace Rivet\Data\Validators\Auth;

use Rivet\Data\Validators\Validator;

class PasswordRenewValidator extends Validator
{
    protected $rules = [
        'password' => ['required', 'current_password:sanctum'],
        'new_password' => ['required', 'string', 'confirmed'],
    ];
}
