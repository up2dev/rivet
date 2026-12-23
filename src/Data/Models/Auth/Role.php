<?php

namespace Rivet\Data\Models\Auth;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Rivet\Data\Models\BaseModel;
use Rivet\Database\Factories\Auth\RoleFactory;

class Role extends BaseModel
{
    use HasFactory, SoftDeletes;

    public $log_uid = 'Role';

    protected $fillable = ['uid', 'name'];

    protected $hidden = ['pivot', 'deleted_at'];

    protected static function newFactory(): Factory
    {
        return RoleFactory::new();
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            config('crud.user_model'), 'user_role'
        )->without('roles');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(
            Permission::class, 'role_permission'
        )->without('roles');
    }
}
