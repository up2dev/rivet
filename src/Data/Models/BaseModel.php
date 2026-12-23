<?php

namespace Rivet\Data\Models;

use Illuminate\Database\Eloquent\Model;

class BaseModel extends Model
{
    use BaseModelTrait, LogTrait, OrderTrait;

    /**
     * Name of the model in the journal, null to leave it out (see LogTrait).
     */
    public $log_uid = null;
}
