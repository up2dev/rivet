<?php

namespace Rivet\Tests\Feature\DBVersion;

use Illuminate\Support\Facades\Schema;
use Rivet\Data\Models\DBVersion;
use Rivet\Tests\TestCase;

/**
 * The SQL script of a version runs once, when it is created.
 */
class DBVersionScriptExecutionTest extends TestCase
{
    public function test_creating_with_a_valid_script_runs_it_and_persists_the_version(): void
    {
        DBVersion::create([
            'version' => '1.0.0',
            'sqlscript' => 'CREATE TABLE dbversion_marker (id INTEGER)',
        ]);

        $this->assertDatabaseHas('dbversions', ['version' => '1.0.0']);
        $this->assertTrue(Schema::hasTable('dbversion_marker'));
    }

    public function test_creating_with_a_broken_script_does_not_persist_the_version(): void
    {
        $version = DBVersion::create([
            'version' => '1.0.1',
            'sqlscript' => 'THIS IS NOT VALID SQL AT ALL;',
        ]);

        $this->assertFalse($version->exists);
        $this->assertDatabaseMissing('dbversions', ['version' => '1.0.1']);
    }

    public function test_updating_an_existing_version_does_not_re_run_its_script(): void
    {
        $version = DBVersion::create([
            'version' => '1.0.2',
            'sqlscript' => 'CREATE TABLE dbversion_marker_2 (id INTEGER)',
        ]);

        $version->comments = 'typo fix';
        $version->save();

        $this->assertDatabaseHas('dbversions', [
            'version' => '1.0.2', 'comments' => 'typo fix',
        ]);
    }
}
