<?php

namespace Rivet\Tests\Feature\Repositories;

use Rivet\Data\Models\Dictionaries\Types\PermissionType;
use Rivet\Data\Repositories\Auth\PermissionRepository;
use Rivet\Data\Repositories\Auth\RoleRepository;
use Rivet\Tests\TestCase;

/**
 * The rights models can be created from their fillable fields.
 */
class RbacMassAssignmentTest extends TestCase
{
    public function test_role_can_be_created_through_its_repository(): void
    {
        $repo = new RoleRepository;

        $repo->create(['uid' => 'EDITOR', 'name' => 'Editor']);

        $this->assertSame('EDITOR', $repo->getModel()->uid);
        $this->assertDatabaseHas('roles', [
            'uid' => 'EDITOR', 'name' => 'Editor',
        ]);
    }

    public function test_permission_can_be_created_through_its_repository(): void
    {
        $type = PermissionType::create([
            'uid' => 'ENDPOINT', 'name' => 'Endpoint',
        ]);

        $repo = new PermissionRepository;

        $repo->create([
            'uid' => 'APP_WIDGET',
            'name' => 'APP_WIDGET',
            'permission_type_id' => $type->id,
        ]);

        $this->assertSame('APP_WIDGET', $repo->getModel()->uid);
        $this->assertDatabaseHas('permissions', [
            'uid' => 'APP_WIDGET', 'permission_type_id' => $type->id,
        ]);
    }

    public function test_permission_type_can_be_created_directly(): void
    {
        PermissionType::create(['uid' => 'MENU', 'name' => 'Menu']);

        $this->assertDatabaseHas('permission_types', [
            'uid' => 'MENU', 'name' => 'Menu',
        ]);
    }
}
