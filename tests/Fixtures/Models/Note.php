<?php

namespace Rivet\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Auth\User;
use Rivet\Data\Models\BaseModel;
use Rivet\Data\Models\InheritanceTrait;

/**
 * Owned by a user, nested, and passing its color and roles to its children.
 */
class Note extends BaseModel
{
    use InheritanceTrait;

    protected $fillable = ['title', 'color'];

    public function inheritanceModel(): array
    {
        return ['cascaded' => ['color', 'roles']];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'note_role')->withPivot('level');
    }
}
