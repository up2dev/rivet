<?php

namespace Rivet\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Rivet\Data\Models\Log\Log;

/**
 * Entry point to the journal: the Log model needs the optional MongoDB
 * package, and must not be loaded while the journal is disabled.
 */
class Journal
{
    public static function isEnabled(): bool
    {
        return (bool) config('logs.is_logged');
    }

    public static function record(string $code, Model|Request|Response|array $data): void
    {
        if (self::isEnabled()) {
            Log::create(['code' => $code, 'data' => $data]);
        }
    }
}
