<?php

namespace Rivet\Tests\Support;

use Rivet\Data\Models\Auth\User;

/**
 * A host application's own user model, recognisable by 'is_host_user'.
 */
class HostUser extends User
{
    protected $table = 'users';

    public function getForeignKey(): string
    {
        return 'user_id';
    }

    protected $appends = ['is_host_user'];

    public function getIsHostUserAttribute(): bool
    {
        return true;
    }
}
