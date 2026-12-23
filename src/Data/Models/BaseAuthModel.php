<?php

namespace Rivet\Data\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class BaseAuthModel extends Authenticatable
{
    use BaseModelTrait, HasApiTokens, LogTrait, Notifiable;

    /**
     * Name of the model in the journal, null to leave it out (see LogTrait).
     */
    public $log_uid = null;
}
