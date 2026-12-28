<?php

namespace Rivet\Data\Repositories\Auth;

use Rivet\Data\Repositories\CRUD;

class RoleRepository extends CRUD
{
    protected $filters = [
        'id' => 'id',
        'uid' => 'uid',
        'name' => 'name',
        'user' => 'relation.users',
    ];

    protected function exposedRelations(): array
    {
        return ['permissions'];
    }
}
