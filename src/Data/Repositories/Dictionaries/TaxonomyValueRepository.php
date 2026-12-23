<?php

namespace Rivet\Data\Repositories\Dictionaries;

use Rivet\Data\Repositories\CRUD;

class TaxonomyValueRepository extends CRUD
{
    protected $filters = [
        'id' => 'id',
        'uid' => 'uid',
        'value' => 'value',
        'taxonomy' => 'relation.taxonomy',
    ];
}
