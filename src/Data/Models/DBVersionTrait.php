<?php

namespace Rivet\Data\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Runs the SQL script of a version when it is created. If the script fails,
 * the version is not saved.
 */
trait DBVersionTrait
{
    protected static function bootDBVersionTrait(): void
    {
        static::creating(function (DBVersion $model) {
            try {
                DB::unprepared($model->sqlscript);
            } catch (\Throwable $exception) {
                Log::error("DBVersion [{$model->version}]: SQL script failed, version not registered", [
                    'error' => $exception->getMessage(),
                ]);

                return false;
            }

            Log::info("DBVersion [{$model->version}]: SQL script executed successfully");
        });
    }
}
