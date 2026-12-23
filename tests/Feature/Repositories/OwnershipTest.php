<?php

namespace Rivet\Tests\Feature\Repositories;

use Rivet\Data\Models\Auth\User;
use Rivet\Tests\Fixtures\Http\Controllers\NoteController;
use Rivet\Tests\Fixtures\Models\Note;
use Rivet\Tests\TestCase;

/**
 * A model with a user_id is limited to its owner.
 */
class OwnershipTest extends TestCase
{
    private User $owner;

    private User $other;

    private Note $note;

    protected function defineRoutes($router): void
    {
        $router->prefix('api/notes')->middleware(['api', 'rivet.auth:sanctum'])
            ->controller(NoteController::class)->group(function ($router) {
                $router->get('/', 'list');
                $router->post('/', 'add');
                $router->get('{uid}', 'show');
                $router->put('{uid}', 'edit');
                $router->delete('{uid}', 'remove');
            });
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createUser('owner');
        $this->other = $this->createUser('other');
        $this->note = new Note(['title' => 'Mine']);
        $this->note->user()->associate($this->owner);
        $this->note->save();
    }

    public function test_the_owner_can_edit_the_row(): void
    {
        $this->actingAs($this->owner, 'sanctum')
            ->putJson("/api/notes/{$this->note->id}", ['title' => 'Edited'])
            ->assertOk()->assertJsonPath('data.title', 'Edited');
    }

    public function test_another_user_can_neither_list_nor_read_nor_edit_nor_delete_it(): void
    {
        $this->actingAs($this->other, 'sanctum');

        $this->getJson('/api/notes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/notes/{$this->note->id}")->assertNotFound();
        $this->putJson("/api/notes/{$this->note->id}", ['title' => 'Stolen'])->assertNotFound();
        $this->deleteJson("/api/notes/{$this->note->id}")->assertNotFound();

        $this->assertSame('Mine', $this->note->fresh()->title);
    }

    public function test_the_owner_cannot_be_chosen_by_the_client(): void
    {
        $this->actingAs($this->other, 'sanctum');

        $this->postJson('/api/notes', ['title' => 'New', 'user_id' => $this->owner->id])
            ->assertCreated();
        $this->assertTrue($this->other->is(Note::firstWhere('title', 'New')->user));

        $this->actingAs($this->owner, 'sanctum')
            ->putJson("/api/notes/{$this->note->id}", ['user_id' => $this->other->id])
            ->assertOk();
        $this->assertTrue($this->owner->is($this->note->fresh()->user));
    }
}
