<?php

namespace Rivet\Tests\Feature\Repositories;

use Rivet\Data\Models\Dictionaries\Taxonomy;
use Rivet\Data\Repositories\CRONTaskRepository;
use Rivet\Data\Repositories\DBVersionRepository;
use Rivet\Data\Repositories\Dictionaries\TaxonomyRepository;
use Rivet\Data\Repositories\Dictionaries\TaxonomyValueRepository;
use Rivet\Tests\TestCase;

/**
 * The other modules can be created from their fillable fields.
 */
class RemainingModulesMassAssignmentTest extends TestCase
{
    public function test_cron_task_can_be_created_through_its_repository(): void
    {
        $repo = new CRONTaskRepository;

        $repo->create([
            'uid' => 'NIGHTLY_CLEANUP',
            'command' => 'app:cleanup',
            'minute' => '0',
            'hour' => '3',
        ]);

        $this->assertSame('NIGHTLY_CLEANUP', $repo->getModel()->uid);
        $this->assertDatabaseHas('crontasks', [
            'uid' => 'NIGHTLY_CLEANUP', 'command' => 'app:cleanup',
        ]);
    }

    public function test_db_version_can_be_created_through_its_repository(): void
    {
        $repo = new DBVersionRepository;

        $repo->create([
            'version' => '1.2.3',
            'sqlscript' => 'ALTER TABLE widgets ADD COLUMN foo INT;',
        ]);

        $this->assertSame('1.2.3', $repo->getModel()->version);
        $this->assertDatabaseHas('dbversions', ['version' => '1.2.3']);
    }

    public function test_taxonomy_can_be_created_through_its_repository(): void
    {
        $repo = new TaxonomyRepository;

        $repo->create([
            'uid' => 'COLORS',
            'name' => 'Colors',
        ]);

        $this->assertSame('COLORS', $repo->getModel()->uid);
        $this->assertDatabaseHas('taxonomies', ['uid' => 'COLORS']);
    }

    public function test_taxonomy_value_can_be_created_linked_to_a_taxonomy(): void
    {
        $taxonomy = Taxonomy::create(['uid' => 'SIZES', 'name' => 'Sizes']);

        $repo = new TaxonomyValueRepository;

        $repo->create([
            'uid' => 'SIZE_M',
            'value' => 'Medium',
            'order' => 2,
            'taxonomy_id' => $taxonomy->id,
        ]);

        $this->assertSame('Medium', $repo->getModel()->value);
        $this->assertDatabaseHas('taxonomy_values', [
            'uid' => 'SIZE_M', 'taxonomy_id' => $taxonomy->id,
        ]);
    }
}
