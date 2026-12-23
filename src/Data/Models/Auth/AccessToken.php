<?php

namespace Rivet\Data\Models\Auth;

use Laravel\Sanctum\PersonalAccessToken;

class AccessToken extends PersonalAccessToken
{
    protected $table = 'user_access_tokens';
}
