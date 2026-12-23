<?php

namespace Rivet\Data\Validators;

class DBVersionValidator extends Validator
{
    protected $rules = [
        'version' => ['required', 'string', 'unique:dbversions,version,:ID:'],
        'sqlscript' => ['required', 'string'],
        'comments' => ['nullable', 'string'],
    ];
}
