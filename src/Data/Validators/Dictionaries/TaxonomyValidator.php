<?php

namespace Rivet\Data\Validators\Dictionaries;

use Rivet\Data\Validators\Validator;

class TaxonomyValidator extends Validator
{
    protected $rules = [
        'uid' => ['required', 'string', 'unique:taxonomies,uid,:ID:'],
        'name' => ['required', 'string'],
        'is_ordered' => ['nullable', 'boolean'],
    ];
}
