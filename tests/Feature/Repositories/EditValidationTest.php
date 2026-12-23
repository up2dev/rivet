<?php

namespace Rivet\Tests\Feature\Repositories;

use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Dictionaries\Types\PermissionType;
use Rivet\Http\Controllers\Auth\RoleController;
use Rivet\Http\Controllers\Auth\UserController;
use Rivet\Http\Controllers\CRONTaskController;
use Rivet\Http\Controllers\Dictionaries\TaxonomyController;
use Rivet\Http\Controllers\Mailing\SendmailController;
use Rivet\Tests\TestCase;

/**
 * The modules routed by the application accept what their validator asks for.
 */
class EditValidationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $modules = [
            'role' => [RoleController::class, 'auth.role'],
            'user' => [UserController::class, 'auth.user'],
            'cron' => [CRONTaskController::class, 'CRONTask'],
            'taxonomy' => [TaxonomyController::class, 'dictionaries.taxonomy'],
            'sendmail' => [SendmailController::class, 'mailing.sendmail'],
        ];

        foreach ($modules as $prefix => [$controller, $validator]) {
            $router->prefix("api/{$prefix}")->middleware(['api', "dataValidation:{$validator},rivet"])
                ->controller($controller)->group(function ($router) {
                    $router->post('/', 'add');
                    $router->put('{uid}', 'edit');
                });
        }
    }

    public function test_a_unique_value_can_be_kept_on_edition_but_not_taken_from_another_row(): void
    {
        $id = $this->postJson('/api/taxonomy', ['uid' => 'COLOR', 'name' => 'Color'])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/taxonomy', ['uid' => 'SIZE', 'name' => 'Size'])->assertCreated();

        $this->putJson("/api/taxonomy/{$id}", ['uid' => 'COLOR', 'name' => 'Colour'])
            ->assertOk()->assertJsonPath('data.name', 'Colour');
        $this->putJson("/api/taxonomy/{$id}", ['uid' => 'SIZE', 'name' => 'Color'])
            ->assertBadRequest()->assertJsonStructure(['data' => ['fields' => ['uid']]]);
    }

    public function test_an_administrator_can_edit_another_user(): void
    {
        $this->actingAs($this->createUser('admin'), 'sanctum');
        $user = $this->createUser('jane');

        $this->putJson("/api/user/{$user->id}", ['login' => 'jane', 'email' => 'new@example.test'])
            ->assertOk()->assertJsonPath('data.email', 'new@example.test');
    }

    public function test_a_role_receives_its_permissions_by_uid_or_id(): void
    {
        $type = PermissionType::create(['uid' => 'ENDPOINT', 'name' => 'Endpoint']);
        $read = Permission::create(['uid' => 'READ', 'name' => 'Read', 'permission_type_id' => $type->id]);
        $write = Permission::create(['uid' => 'WRITE', 'name' => 'Write', 'permission_type_id' => $type->id]);
        $role = Role::create(['uid' => 'ADMIN', 'name' => 'Admin']);

        $this->putJson("/api/role/{$role->id}", ['name' => 'Admin', 'permissions' => [
            ['uid' => 'READ'],
            ['id' => $write->id, 'uid' => 'WRITE', 'name' => 'Write'],
        ]])->assertOk();

        $this->assertEqualsCanonicalizing(
            [$read->id, $write->id], $role->permissions()->pluck('permissions.id')->all()
        );
    }

    public function test_a_nested_error_is_nested_like_the_payload(): void
    {
        $role = Role::create(['uid' => 'ADMIN', 'name' => 'Admin']);

        $this->putJson("/api/role/{$role->id}", ['name' => 'Admin', 'permissions' => [['uid' => 'NONE']]])
            ->assertBadRequest()
            ->assertJsonPath('data.fields.permissions.0.uid.0', 'The selected uid is invalid.');
    }

    public function test_a_cron_task_can_be_created(): void
    {
        $this->postJson('/api/cron', ['uid' => 'DAILY', 'command' => 'inspire', 'hour' => '8'])
            ->assertCreated()->assertJsonPath('data.command', 'inspire');
    }

    public function test_an_email_can_be_created_from_its_validated_format(): void
    {
        $this->postJson('/api/sendmail', [
            'subject' => 'Hello',
            'from' => ['email' => 'from@example.test', 'name' => 'From'],
            'to' => [['email' => 'to@example.test', 'name' => 'To']],
            'content' => ['template' => 'rivet::emails.user.logins', 'attributes' => ['logins' => ['a']]],
        ])->assertCreated()
            ->assertJsonPath('data.from', ['address' => 'from@example.test', 'name' => 'From'])
            ->assertJsonPath('data.to.0.address', 'to@example.test');
    }
}
