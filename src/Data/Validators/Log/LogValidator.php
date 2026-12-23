<?php

namespace Rivet\Data\Validators\Log;

use Rivet\Data\Validators\Validator;

class LogValidator extends Validator
{
    protected $rules = [
        'process' => ['string', 'required'],
        'source' => ['string', 'required'],
        'code' => ['string', 'required'],
        'data' => ['array', 'required'],
    ];
}
