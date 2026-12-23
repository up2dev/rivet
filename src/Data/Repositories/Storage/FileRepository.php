<?php

namespace Rivet\Data\Repositories\Storage;

use Rivet\Data\Repositories\CRUD;

class FileRepository extends CRUD
{
    protected $filters = [
        'id' => 'id',
        'name' => 'name',
        'extension' => 'extension',
        'size' => 'size',
        'media' => 'relation.media',
    ];
}
