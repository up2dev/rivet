<?php

namespace Rivet\Data\Validators\Auth;

use Rivet\Data\Validators\Validator;

class RoleValidator extends Validator
{
    protected $rules = [
        'uid' => ['required', 'string', 'unique:roles,uid'],
        'name' => ['required', 'string'],
        'permissions' => ['array'],
        'permissions.*' => ['array'],
        'permissions.*.uid' => ['required', 'exists:permissions,uid', 'distinct'],
    ];

    /**
     * The uid of a role cannot be changed.
     */
    protected $edit_rules = [
        'name' => ['required', 'string'],
        'permissions' => ['array'],
        'permissions.*' => ['array'],
        'permissions.*.uid' => ['exists:permissions,uid', 'distinct'],
    ];
}
