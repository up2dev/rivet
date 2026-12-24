<?php

namespace Rivet\Tests\Feature\Auth;

use Illuminate\Support\Facades\Route;
use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Auth\User;
use Rivet\Http\Controllers\Dictionaries\TaxonomyController;
use Rivet\Http\Controllers\Dictionaries\TaxonomyValueController;
use Rivet\Tests\TestCase;

class PermissionTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        Route::middleware(['api', 'rivet.auth:sanctum'])->prefix('api')->group(function () {
            Route::get('taxonomies', [TaxonomyController::class, 'list']);
            Route::get('taxonomyvalues', [TaxonomyValueController::class, 'list']);
            Route::delete('taxonomyvalues/{uid}', [TaxonomyValueController::class, 'remove']);
        });
    }

    private function userWith(string $permission): User
    {
        $this->artisan('rivet:permission:sync');

        $role = Role::create(['uid' => 'READER', 'name' => 'Reader']);
        $role->permissions()->attach(Permission::firstWhere('uid', $permission));
        $user = $this->createUser();
        $user->roles()->attach($role);

        return $user;
    }

    public function test_a_permission_does_not_open_a_controller_with_a_longer_name(): void
    {
        $this->actingAs($this->userWith('RAT_DICTIONARIESTAXONOMY'), 'sanctum');

        $this->getJson('/api/taxonomies')->assertOk();
        $this->getJson('/api/taxonomyvalues')->assertForbidden();
    }

    public function test_a_permission_does_not_open_a_controller_with_a_shorter_name(): void
    {
        $this->actingAs($this->userWith('RAT_DICTIONARIESTAXONOMYVALUE'), 'sanctum');

        $this->getJson('/api/taxonomyvalues')->assertOk();
        $this->getJson('/api/taxonomies')->assertForbidden();
    }

    public function test_a_write_permission_also_gives_the_read_access(): void
    {
        $this->actingAs($this->userWith('RAT_DICTIONARIESTAXONOMYVALUE_REMOVE'), 'sanctum');

        $this->getJson('/api/taxonomyvalues')->assertOk();
    }
}
