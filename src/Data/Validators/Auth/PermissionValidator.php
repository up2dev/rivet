<?php

namespace Rivet\Data\Validators\Auth;

use Rivet\Data\Validators\Validator;

class PermissionValidator extends Validator
{
    protected $rules = [
        'uid' => ['required', 'unique:permissions,uid,:ID:'],
        'name' => ['required'],
        'permission_type_id' => ['required', 'exists:permission_types,id'],
    ];
}
