<?php

namespace Rivet\Data\Validators\Mailing;

use Rivet\Data\Validators\Validator;

class SendmailValidator extends Validator
{
    protected $rules = [
        'subject' => ['required', 'string'],
        'from.email' => ['required', 'email'],
        'from.name' => ['required', 'string'],
        'to' => ['required', 'array', 'min:1'],
        'to.*' => ['array'],
        'to.*.email' => ['required', 'email'],
        'to.*.name' => ['required', 'string'],
        'content.template' => ['required', 'string'],
        'content.attributes' => ['required', 'array'],
    ];
}
