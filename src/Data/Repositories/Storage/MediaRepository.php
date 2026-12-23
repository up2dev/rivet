<?php

namespace Rivet\Data\Repositories\Storage;

use Rivet\Data\Repositories\CRUD;

class MediaRepository extends CRUD
{
    protected $filters = [
        'id' => 'id',
        'uid' => 'uid',
        'name' => 'name',
        'mimetype' => 'mimetype',
    ];
}
