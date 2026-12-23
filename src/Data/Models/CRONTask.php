<?php

namespace Rivet\Data\Models;

/**
 * Declares a scheduled task. Rivet does not run it: see docs/USAGE.md.
 */
class CRONTask extends BaseModel
{
    protected $table = 'crontasks';

    protected $fillable = [
        'uid', 'command', 'minute', 'hour', 'day', 'month', 'year',
    ];
}
