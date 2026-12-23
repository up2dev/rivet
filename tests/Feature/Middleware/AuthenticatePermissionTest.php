<?php

namespace Rivet\Tests\Feature\Middleware;

use Illuminate\Http\Request;
use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Auth\User;
use Rivet\Data\Models\Dictionaries\Types\PermissionType;
use Rivet\Tests\TestCase;

/**
 * Access to a route depends on its registered permission.
 */
class AuthenticatePermissionTest extends TestCase
{
    public function test_a_route_with_no_registered_permission_is_open_to_any_authenticated_user(): void
    {
        $user = User::create([
            'login' => 'noperm',
            'email' => 'noperm@example.test',
            'email_verified_at' => now(),
            'password' => 'Passw0rd!',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/auth');

        $response->assertStatus(200);
    }

    public function test_a_route_with_a_registered_permission_rejects_a_user_without_it(): void
    {
        $uid = $this->uidForGetAuth();

        PermissionType::create(['uid' => 'ENDPOINT', 'name' => 'Endpoint']);
        Permission::create([
            'uid' => $uid,
            'name' => $uid,
            'permission_type_id' => PermissionType::firstWhere('uid', 'ENDPOINT')->id,
        ]);

        $user = User::create([
            'login' => 'norole',
            'email' => 'norole@example.test',
            'email_verified_at' => now(),
            'password' => 'Passw0rd!',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/auth');

        $response->assertStatus(403);
    }

    public function test_a_route_with_a_registered_permission_allows_a_user_with_the_right_role(): void
    {
        $uid = $this->uidForGetAuth();

        PermissionType::create(['uid' => 'ENDPOINT', 'name' => 'Endpoint']);
        $permission = Permission::create([
            'uid' => $uid,
            'name' => $uid,
            'permission_type_id' => PermissionType::firstWhere('uid', 'ENDPOINT')->id,
        ]);

        $role = Role::create(['uid' => 'VIEWER', 'name' => 'Viewer']);
        $role->permissions()->attach($permission->id);

        $user = User::create([
            'login' => 'hasrole',
            'email' => 'hasrole@example.test',
            'email_verified_at' => now(),
            'password' => 'Passw0rd!',
        ]);
        $user->roles()->attach($role->id);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/auth');

        $response->assertStatus(200);
    }

    private function uidForGetAuth(): string
    {
        $route = app('router')->getRoutes()->match(
            Request::create('/api/auth', 'GET')
        );

        return ra_to_uid($route);
    }
}
