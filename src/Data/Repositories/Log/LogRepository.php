<?php

namespace Rivet\Data\Repositories\Log;

use Rivet\Data\Repositories\CRUD;

class LogRepository extends CRUD
{
    protected $filters = [
        'id' => '_id',
        'process' => 'process',
        'source' => 'source',
        'code' => 'code',
        'data' => 'data',
        'created_at' => 'created_at',
    ];
}
