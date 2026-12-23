<?php

namespace Rivet\Tests\Feature\Repositories;

use Rivet\Tests\Fixtures\Http\Controllers\WidgetController;
use Rivet\Tests\Fixtures\Models\Widget;
use Rivet\Tests\Fixtures\Models\WidgetCategory;
use Rivet\Tests\TestCase;

/**
 * The operators of ?filters= and ?sort=.
 */
class CrudQueryDslTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->middleware('api')->group(function ($router) {
            $router->get('widgets', [WidgetController::class, 'list']);
        });
    }

    public function test_greater_than_operator(): void
    {
        $a = Widget::create(['name' => 'A']);
        Widget::create(['name' => 'B']);
        Widget::create(['name' => 'C']);

        $this->getJson("widgets?filters=id:gt({$a->id})")
            ->assertJsonCount(2, 'data');
    }

    public function test_greater_than_or_equal_operator(): void
    {
        Widget::create(['name' => 'A']);
        $b = Widget::create(['name' => 'B']);
        Widget::create(['name' => 'C']);

        $this->getJson("widgets?filters=id:gte({$b->id})")
            ->assertJsonCount(2, 'data');
    }

    public function test_less_than_operator(): void
    {
        Widget::create(['name' => 'A']);
        Widget::create(['name' => 'B']);
        $c = Widget::create(['name' => 'C']);

        $this->getJson("widgets?filters=id:lt({$c->id})")
            ->assertJsonCount(2, 'data');
    }

    public function test_not_equal_operator(): void
    {
        Widget::create(['name' => 'A']);
        $b = Widget::create(['name' => 'B']);
        Widget::create(['name' => 'C']);

        $this->getJson("widgets?filters=id:neq({$b->id})")
            ->assertJsonCount(2, 'data');
    }

    public function test_in_operator(): void
    {
        $a = Widget::create(['name' => 'A']);
        Widget::create(['name' => 'B']);
        $c = Widget::create(['name' => 'C']);

        $response = $this->getJson("widgets?filters=id:in({$a->id},{$c->id})");

        $response->assertJsonCount(2, 'data');
    }

    public function test_between_operator(): void
    {
        $a = Widget::create(['name' => 'A']);
        Widget::create(['name' => 'B']);
        $c = Widget::create(['name' => 'C']);

        $response = $this->getJson("widgets?filters=id:btw({$a->id},{$c->id})");

        $response->assertJsonCount(3, 'data');
    }

    public function test_null_operator(): void
    {
        $category = WidgetCategory::create(['name' => 'Tools']);
        Widget::create(['name' => 'Loose']);
        $categorized = Widget::create(['name' => 'Sorted']);
        $categorized->category()->associate($category);
        $categorized->save();

        $response = $this->getJson('widgets?filters=category_raw:n(1)');

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'Loose');
    }

    public function test_is_true_operator(): void
    {
        Widget::create(['name' => 'On', 'is_active' => true]);
        Widget::create(['name' => 'Off', 'is_active' => false]);

        $this->getJson('widgets?filters=active:ist(1)')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'On');
    }

    public function test_is_false_operator(): void
    {
        Widget::create(['name' => 'On', 'is_active' => true]);
        Widget::create(['name' => 'Off', 'is_active' => false]);

        $this->getJson('widgets?filters=active:isf(1)')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Off');
    }

    public function test_or_bitwise_combination(): void
    {
        Widget::create(['name' => 'Alpha']);
        Widget::create(['name' => 'Beta']);
        Widget::create(['name' => 'Gamma']);

        $response = $this->getJson(
            'widgets?filters=name:lk(Alpha)|u|name:lk(Beta)'
        );

        $response->assertJsonCount(2, 'data');
    }

    public function test_explicit_and_bitwise_combination(): void
    {
        Widget::create(['name' => 'Match', 'is_active' => true]);
        Widget::create(['name' => 'Match', 'is_active' => false]);
        Widget::create(['name' => 'Other', 'is_active' => true]);

        $response = $this->getJson(
            'widgets?filters=name:lk(Match)|n|active:ist(1)'
        );

        $response->assertJsonCount(1, 'data');
    }

    public function test_filtering_by_related_model_field(): void
    {
        $tools = WidgetCategory::create(['name' => 'Tools']);
        $toys = WidgetCategory::create(['name' => 'Toys']);

        $hammer = Widget::create(['name' => 'Hammer']);
        $hammer->category()->associate($tools);
        $hammer->save();

        $yoyo = Widget::create(['name' => 'Yoyo']);
        $yoyo->category()->associate($toys);
        $yoyo->save();

        $response = $this->getJson('widgets?filters=category.name:eq(Tools)');

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'Hammer');
    }

    public function test_sorting_by_related_model_field(): void
    {
        $b_category = WidgetCategory::create(['name' => 'B Category']);
        $a_category = WidgetCategory::create(['name' => 'A Category']);

        $first = Widget::create(['name' => 'First']);
        $first->category()->associate($b_category);
        $first->save();

        $second = Widget::create(['name' => 'Second']);
        $second->category()->associate($a_category);
        $second->save();

        $response = $this->getJson('widgets?sort=category.name');

        $response->assertJsonPath('data.0.name', 'Second');
        $response->assertJsonPath('data.1.name', 'First');
    }
}
