<?php

namespace Rivet\Data\Repositories\Auth;

use Rivet\Data\Repositories\CRUD;

class UserRepository extends CRUD
{
    protected $filters = [
        'id' => 'id',
        'login' => 'login',
        'email' => 'email',
        'role' => 'relation.roles',
        'is_active' => 'is_active',
    ];

    public function __construct()
    {
        parent::__construct(config('crud.user_model'));
    }

    protected function exposedRelations(): array
    {
        return ['roles', 'roles.permissions'];
    }
}
