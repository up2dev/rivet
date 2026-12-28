<?php

namespace Rivet\Tests\Feature\Repositories;

use PHPUnit\Framework\Attributes\DataProvider;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Auth\User;
use Rivet\Http\Controllers\Auth\RoleController;
use Rivet\Tests\TestCase;

/**
 * ?with= and ?sort= take names from the client: only relations are called, and
 * ?with= only loads those the repository exposes.
 */
class RelationLoadingTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->get('api/roles', [RoleController::class, 'list'])->middleware('api');
        $router->post('api/roles', [RoleController::class, 'add'])->middleware('api');
        $router->put('api/roles/{uid}', [RoleController::class, 'edit'])->middleware('api');
    }

    public static function forbiddenNames(): array
    {
        return array_map(fn (string $name) => [$name], [
            'truncate', 'delete', 'forceDelete', 'permissions.truncate', 'unknown', 'newFactory',
        ]);
    }

    #[DataProvider('forbiddenNames')]
    public function test_a_name_that_is_not_a_relation_is_never_called(string $name): void
    {
        Role::create(['uid' => 'ADMIN', 'name' => 'Admin']);

        $this->getJson("/api/roles?with={$name}")->assertOk();
        $this->getJson("/api/roles?sort={$name}.name")->assertBadRequest();

        $this->assertSame(1, Role::count());
    }

    #[DataProvider('forbiddenNames')]
    public function test_login_never_calls_it_either(string $name): void
    {
        $this->createUser();

        $this->postJson("/api/auth/login?with={$name}", ['login' => 'jdoe', 'password' => 'Passw0rd!'])
            ->assertOk();

        $this->assertSame(1, User::count());
    }

    public function test_a_field_cannot_call_a_method_either(): void
    {
        $role = Role::create(['uid' => 'ADMIN', 'name' => 'Admin']);

        $this->putJson("/api/roles/{$role->id}", ['name' => 'Admin', 'delete_id' => null])->assertOk();

        $this->assertModelExists($role);
    }

    public function test_relations_are_loaded_by_login_and_lists(): void
    {
        $role = Role::create(['uid' => 'ADMIN', 'name' => 'Admin']);
        $this->createUser()->roles()->attach($role);

        $this->postJson('/api/auth/login?with=roles.permissions', ['login' => 'jdoe', 'password' => 'Passw0rd!'])
            ->assertOk()->assertJsonPath('data.user.roles.0.permissions', []);
        $this->getJson('/api/roles?with=permissions')
            ->assertOk()->assertJsonPath('data.0.permissions', []);
        $this->postJson('/api/roles?with=permissions', ['uid' => 'NEW', 'name' => 'New'])
            ->assertCreated()->assertJsonPath('data.permissions', []);
    }

    public function test_a_relation_that_is_not_exposed_is_not_loaded(): void
    {
        $role = Role::create(['uid' => 'ADMIN', 'name' => 'Admin']);
        $user = $this->createUser();
        $user->roles()->attach($role);

        $this->getJson('/api/roles?with=users:permissions')
            ->assertOk()->assertJsonMissingPath('data.0.users')->assertJsonPath('data.0.permissions', []);
        $this->postJson('/api/auth/login?with=roles.users', ['login' => 'jdoe', 'password' => 'Passw0rd!'])
            ->assertOk()->assertJsonMissingPath('data.user.roles.0.users');
        $this->actingAs($user, 'sanctum')->getJson('/api/auth?with=roles.users')
            ->assertOk()->assertJsonMissingPath('data.roles.0.users');
    }

    public function test_listing_costs_no_query_per_row(): void
    {
        foreach (range(1, 10) as $i) {
            Role::create(['uid' => "ROLE_{$i}", 'name' => 'Role']);
        }

        $this->expectsDatabaseQueryCount(2);
        $this->getJson('/api/roles')->assertOk()->assertJsonCount(10, 'data');
    }
}
