<?php

namespace Rivet\Tests\Fixtures\Repositories;

use Rivet\Data\Repositories\CRUD;
use Rivet\Tests\Fixtures\Models\Widget;

class WidgetRepository extends CRUD
{
    public function __construct()
    {
        parent::__construct(Widget::class);
    }

    protected $filters = [
        'id' => 'id',
        'name' => 'name',
        'active' => 'is_active',
        'category_raw' => 'category_id',
        'category' => 'relation.category',
    ];
}
