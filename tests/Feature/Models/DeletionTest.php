<?php

namespace Rivet\Tests\Feature\Models;

use Illuminate\Support\Facades\DB;
use Rivet\Data\Models\Dictionaries\Taxonomy;
use Rivet\Tests\TestCase;

class DeletionTest extends TestCase
{
    public function test_a_soft_delete_frees_the_unique_values_and_anonymizes_the_user(): void
    {
        $user = $this->createUser();
        $user->delete();

        $row = DB::table('users')->first();
        $this->assertNotNull($row->deleted_at);
        $this->assertNotSame('jdoe', $row->login);
        $this->assertNotSame('jdoe@example.test', $row->email);
        $this->assertNull($row->password);

        $this->createUser();
        $this->assertSame(2, DB::table('users')->count());
    }

    public function test_a_row_deleted_for_good_does_not_come_back(): void
    {
        $this->createUser()->forceDelete();
        Taxonomy::create(['uid' => 'SIZE', 'name' => 'Size'])->forceDelete();

        $this->assertSame(0, DB::table('users')->count());
        $this->assertSame(0, DB::table('taxonomies')->count());
    }
}
