<?php

namespace Rivet\Tests\Fixtures\Repositories;

use Rivet\Data\Repositories\CRUD;
use Rivet\Tests\Fixtures\Models\Note;

class NoteRepository extends CRUD
{
    protected $filters = ['title' => 'title'];

    public function __construct()
    {
        parent::__construct(Note::class);
    }
}
