<?php

namespace Rivet\Data\Models;

class DBVersion extends BaseModel
{
    use DBVersionTrait;

    protected $table = 'dbversions';

    protected $fillable = ['version', 'sqlscript', 'comments'];
}
