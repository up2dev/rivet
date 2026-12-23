<?php

namespace Rivet\Tests\Feature\Auth;

use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Auth\User;
use Rivet\Http\Controllers\Auth\UserController;
use Rivet\Tests\TestCase;

/**
 * Users have no owner: access to them only depends on the permissions.
 */
class UserAdministrationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->prefix('api/user')->controller(UserController::class)
            ->middleware(['api', 'rivet.auth:sanctum', 'dataValidation:auth.user,rivet'])
            ->group(function ($router) {
                $router->get('/', 'list');
                $router->get('{uid}', 'show');
                $router->post('/', 'add');
                $router->put('{uid}', 'edit');
                $router->delete('{uid}', 'remove');
            });
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('rivet:permission:sync');
        $this->artisan('rivet:role:create', ['uid' => 'ADMIN', 'name' => 'Admin', '--all-permissions' => true]);
    }

    public function test_an_administrator_manages_the_other_users(): void
    {
        $admin = $this->createUser('admin');
        $admin->roles()->attach(Role::firstWhere('uid', 'ADMIN'));
        $this->actingAs($admin, 'sanctum');

        $id = $this->postJson('/api/user', [
            'login' => 'jane', 'email' => 'jane@example.test', 'roles' => [['uid' => 'ADMIN']],
        ])->assertCreated()->json('data.id');

        $this->getJson('/api/user')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/user/{$id}")->assertOk()->assertJsonPath('data.login', 'jane');
        $this->putJson("/api/user/{$id}", ['login' => 'jane2', 'email' => 'jane@example.test', 'roles' => []])
            ->assertOk()->assertJsonPath('data.login', 'jane2');
        $this->assertSame(0, User::find($id)->roles()->count());
        $this->deleteJson("/api/user/{$id}")->assertOk();

        $this->assertSoftDeleted('users', ['id' => $id]);
    }

    public function test_a_user_without_the_permissions_is_refused(): void
    {
        $user = $this->createUser('jane');
        $this->actingAs($user, 'sanctum');

        $this->assertTrue(Permission::where('uid', 'LIKE', 'RAU_AUTHUSER%')->exists());
        $this->getJson('/api/user')->assertForbidden();
        $this->postJson('/api/user', ['login' => 'x', 'email' => 'x@example.test'])->assertForbidden();
        $this->putJson("/api/user/{$user->id}", ['login' => 'x', 'email' => 'x@example.test'])->assertForbidden();
        $this->deleteJson("/api/user/{$user->id}")->assertForbidden();

        $this->getJson('/api/auth')->assertOk();
    }
}
