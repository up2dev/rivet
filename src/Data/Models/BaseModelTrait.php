<?php

namespace Rivet\Data\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * On soft delete, frees the unique values of the row and anonymizes the users.
 */
trait BaseModelTrait
{
    protected static function bootBaseModelTrait(): void
    {
        static::deleted(function (Model $model) {
            // Only a soft-deleted model still exists: saving a row deleted for
            // good would insert it again.
            if (! $model->exists || ! Schema::hasColumn($model->getTable(), 'deleted_at')) {
                return;
            }

            $attributes = $model->getAttributes();

            foreach (['uid', 'login'] as $key) {
                if (isset($attributes[$key])) {
                    $model->$key = Str::remove(['=', '+', '/'], base64_encode($model->$key));
                }
            }

            if (isset($attributes['email'])) {
                $model->email = Hash::make($model->email);
            }

            if (isset($attributes['password'])) {
                $model->password = null;
            }

            $model->saveQuietly();
        });
    }
}
