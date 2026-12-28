<?php

namespace Rivet\Tests\Fixtures\Data\Validators;

use Rivet\Data\Validators\Validator;

class StatsValidator extends Validator
{
    protected $rules = ['year' => 'required|integer'];
}
