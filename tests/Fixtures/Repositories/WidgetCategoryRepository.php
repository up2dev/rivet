<?php

namespace Rivet\Tests\Fixtures\Repositories;

use Rivet\Data\Repositories\CRUD;
use Rivet\Tests\Fixtures\Models\WidgetCategory;

class WidgetCategoryRepository extends CRUD
{
    public function __construct()
    {
        parent::__construct(WidgetCategory::class);
    }

    protected $filters = ['name' => 'name'];

    protected function register(array $fields): bool
    {
        return $this->defaultRegister($fields);
    }
}
