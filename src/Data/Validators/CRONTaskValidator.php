<?php

namespace Rivet\Data\Validators;

class CRONTaskValidator extends Validator
{
    protected $rules = [
        'uid' => ['required', 'string', 'unique:crontasks,uid,:ID:'],
        'command' => ['required', 'string'],
        'minute' => ['string'],
        'hour' => ['string'],
        'day' => ['string'],
        'month' => ['string'],
        'year' => ['string'],
    ];
}
