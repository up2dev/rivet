<?php

namespace Rivet\Data\Models\Auth;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Rivet\Data\Models\BaseModel;
use Rivet\Data\Models\Dictionaries\Types\PermissionType;
use Rivet\Database\Factories\Auth\PermissionFactory;

/**
 * Restricts the routes whose uid (see ra_to_uid()) it matches to the roles
 * holding it.
 */
class Permission extends BaseModel
{
    use HasFactory, SoftDeletes;

    public $log_uid = 'Permission';

    protected $fillable = ['uid', 'name', 'permission_type_id'];

    protected $appends = ['routes'];

    protected $hidden = ['pivot', 'permission_type_id', 'deleted_at'];

    protected static function newFactory(): Factory
    {
        return PermissionFactory::new();
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permission')->without('permissions');
    }

    public function permissionType(): BelongsTo
    {
        return $this->belongsTo(PermissionType::class)->without('permissions');
    }

    public function type(): BelongsTo
    {
        return $this->permissionType();
    }

    /**
     * The protected routes: those of one action ('RAR_AUTHROLE_EDIT') or, for a
     * controller ('RAR_AUTHROLE'), those without a permission of their own.
     *
     * @return Attribute<Collection<int, array{uid: string, uri: string, method: string[]}>, never>
     */
    protected function routes(): Attribute
    {
        return Attribute::get(fn () => $this->findRoutes());
    }

    private function findRoutes(): Collection
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('rivet.auth:sanctum', $route->middleware()))
            ->map(fn ($route) => [
                'uid' => ra_to_uid($route), 'uri' => $route->uri, 'method' => $route->methods,
            ]);

        $own = $routes->filter(fn (array $route) => Str::startsWith($this->uid, $route['uid']));

        if ($own->isNotEmpty()) {
            return $own->values();
        }

        $others = self::pluck('uid');

        return $routes
            ->filter(fn (array $route) => Str::startsWith($route['uid'], "{$this->uid}_"))
            ->reject(fn (array $route) => $others->contains(
                fn (string $uid) => Str::startsWith($uid, $route['uid'])
            ))
            ->values();
    }
}
