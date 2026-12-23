<?php

namespace Rivet\Tests\Fixtures\Http\Controllers;

use Rivet\Http\Controllers\BaseController;
use Rivet\Tests\Fixtures\Repositories\NoteRepository;

class NoteController extends BaseController
{
    public function __construct()
    {
        parent::__construct(new NoteRepository);
    }
}
