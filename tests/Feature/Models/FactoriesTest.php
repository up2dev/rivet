<?php

namespace Rivet\Tests\Feature\Models;

use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestWith;
use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Auth\User;
use Rivet\Data\Models\Dictionaries\TaxonomyValue;
use Rivet\Data\Models\Storage\File;
use Rivet\Tests\TestCase;

class FactoriesTest extends TestCase
{
    #[TestWith([Permission::class])]
    #[TestWith([Role::class])]
    #[TestWith([User::class])]
    #[TestWith([TaxonomyValue::class])]
    #[TestWith([File::class])]
    public function test_a_model_can_be_created_from_its_factory(string $model): void
    {
        Mail::fake();

        $this->assertModelExists($model::factory()->create());
    }
}
