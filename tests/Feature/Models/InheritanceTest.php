<?php

namespace Rivet\Tests\Feature\Models;

use Rivet\Data\Models\Auth\Role;
use Rivet\Tests\Fixtures\Models\Note;
use Rivet\Tests\Fixtures\Repositories\NoteRepository;
use Rivet\Tests\TestCase;

class InheritanceTest extends TestCase
{
    private Note $root;

    private Note $child;

    private Note $grandchild;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = $this->createNote('root');
        $this->child = $this->createNote('child', $this->root);
        $this->grandchild = $this->createNote('grandchild', $this->child);
    }

    public function test_a_cascaded_attribute_reaches_every_level(): void
    {
        $this->root->fresh()->update(['title' => 'renamed', 'color' => 'blue']);

        $this->assertSame('blue', $this->child->fresh()->color);
        $this->assertSame('blue', $this->grandchild->fresh()->color);
        $this->assertSame('child', $this->child->fresh()->title);
    }

    public function test_an_overridden_attribute_is_kept(): void
    {
        $this->child->update(['color' => 'green']);

        $this->root->fresh()->update(['color' => 'blue']);

        $this->assertSame('green', $this->child->fresh()->color);
    }

    public function test_relations_are_synced_with_their_pivot(): void
    {
        Role::create(['uid' => 'ADMIN', 'name' => 'Admin']);

        (new NoteRepository)->update(
            ['roles' => [['uid' => 'ADMIN', 'level' => 'high']]], $this->root->id
        );

        $this->assertSame('high', $this->root->roles()->first()->pivot->level);
        $this->assertSame('high', $this->grandchild->roles()->first()->pivot->level);
    }

    private function createNote(string $title, ?Note $parent = null): Note
    {
        $note = new Note(['title' => $title, 'color' => 'red']);
        $note->parent()->associate($parent);
        $note->save();

        return $note;
    }
}
