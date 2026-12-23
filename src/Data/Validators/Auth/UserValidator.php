<?php

namespace Rivet\Data\Validators\Auth;

use Rivet\Data\Validators\Validator;

class UserValidator extends Validator
{
    protected $rules = [
        'login' => ['required', 'string', 'unique:users,login,:ID:'],
        'email' => ['required', 'email'],
        'roles' => ['array'],
        'roles.*' => ['array'],
        'roles.*.uid' => ['required', 'exists:roles,uid', 'distinct'],
    ];
}
