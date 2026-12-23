<?php

namespace Rivet\Data\Repositories\Dictionaries;

use Rivet\Data\Repositories\CRUD;

class TaxonomyRepository extends CRUD
{
    protected $filters = [
        'id' => 'id',
        'uid' => 'uid',
        'name' => 'name',
    ];
}
