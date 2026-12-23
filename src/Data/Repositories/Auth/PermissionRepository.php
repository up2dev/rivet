<?php

namespace Rivet\Data\Repositories\Auth;

use Rivet\Data\Repositories\CRUD;

class PermissionRepository extends CRUD
{
    protected $filters = [
        'id' => 'id',
        'uid' => 'uid',
        'name' => 'name',
        'type' => 'relation.permissionType',
        'role' => 'relation.roles',
    ];
}
