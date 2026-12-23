<?php

namespace Rivet\Tests\Feature\Repositories;

use Rivet\Tests\Fixtures\Repositories\WidgetRepository;
use Rivet\Tests\TestCase;

/**
 * Only the $fillable columns can be written by the client.
 */
class MassAssignmentProtectionTest extends TestCase
{
    public function test_it_ignores_fields_not_declared_fillable_on_create(): void
    {
        $repo = new WidgetRepository;

        $repo->create([
            'name' => 'Acme Widget',
            'secret_internal_flag' => 'should-not-be-writable',
        ]);

        $model = $repo->getModel();

        $this->assertSame('Acme Widget', $model->name);
        $this->assertNull($model->secret_internal_flag);
        $this->assertDatabaseHas('widgets', [
            'name' => 'Acme Widget',
            'secret_internal_flag' => null,
        ]);
    }

    public function test_it_still_writes_declared_fillable_fields_on_update(): void
    {
        $repo = new WidgetRepository;
        $repo->create(['name' => 'Original']);
        $id = $repo->getModel()->id;

        $repo->update(['name' => 'Renamed'], $id);

        $this->assertSame('Renamed', $repo->getModel()->fresh()->name);
    }

    public function test_mass_create_also_ignores_non_fillable_fields(): void
    {
        $repo = new WidgetRepository;

        $repo->massCreate([
            ['name' => 'One', 'secret_internal_flag' => 'x'],
            ['name' => 'Two', 'secret_internal_flag' => 'y'],
        ]);

        $this->assertDatabaseHas('widgets', [
            'name' => 'One', 'secret_internal_flag' => null,
        ]);
        $this->assertDatabaseHas('widgets', [
            'name' => 'Two', 'secret_internal_flag' => null,
        ]);
    }
}
