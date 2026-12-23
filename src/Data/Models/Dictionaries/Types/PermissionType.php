<?php

namespace Rivet\Data\Models\Dictionaries\Types;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\BaseModel;
use Rivet\Database\Factories\Auth\PermissionTypeFactory;

class PermissionType extends BaseModel
{
    use HasFactory, SoftDeletes;

    public $log_uid = 'PermissionType';

    protected $fillable = ['uid', 'name'];

    protected $hidden = ['deleted_at'];

    protected static function newFactory(): Factory
    {
        return PermissionTypeFactory::new();
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(
            Permission::class
        )->without('permissionType')->without('type');
    }
}
