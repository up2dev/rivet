<?php

namespace Rivet\Data\Validators\Dictionaries;

use Rivet\Data\Validators\Validator;

class TaxonomyValueValidator extends Validator
{
    protected $rules = [
        'uid' => ['string', 'required', 'unique:taxonomy_values,uid,:ID:'],
        'value' => ['string', 'required'],
        'order' => ['integer', 'nullable', 'min:1'],
        'taxonomy_uid' => ['string', 'required', 'exists:taxonomies,uid'],
    ];
}
