<?php

namespace Rivet\Data\Models;

use Illuminate\Database\Eloquent\Model;
use Rivet\Data\Models\Auth\User;
use Rivet\Data\Models\Log\Log;
use Rivet\Support\Journal;

/**
 * Journals the creation, update and deletion of the models with a $log_uid.
 */
trait LogTrait
{
    protected static function bootLogTrait(): void
    {
        static::created(fn (Model $model) => self::logEvent('DB-CREATED', $model));
        static::updated(fn (Model $model) => self::logEvent('DB-UPDATED', $model));
        static::deleted(function (Model $model) {
            self::logEvent('DB-DELETED', $model);

            if ($model instanceof User && Journal::isEnabled()) {
                self::anonymizeLogs($model);
            }
        });
    }

    private static function logEvent(string $code, Model $model): void
    {
        if (! is_null($model->log_uid)) {
            Journal::record($code, $model);
        }
    }

    /**
     * Replace the login and email of a deleted user in its past entries by
     * the values left by BaseModelTrait.
     */
    private static function anonymizeLogs(User $user): void
    {
        $logs = Log::where('data.uid', 'LIKE', '%User%')
            ->where('data.attributes.id', $user->id)->get();

        foreach ($logs as $log) {
            $data = $log->data;

            foreach (['attributes', 'original'] as $state) {
                foreach (['login', 'email'] as $field) {
                    if (isset($data[$state][$field])) {
                        $data[$state][$field] = $user->$field;
                    }
                }
            }

            $log->data = $data;
            $log->save();
        }
    }
}
