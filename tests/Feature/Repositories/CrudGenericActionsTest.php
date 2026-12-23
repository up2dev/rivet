<?php

namespace Rivet\Tests\Feature\Repositories;

use Rivet\Tests\Fixtures\Http\Controllers\WidgetController;
use Rivet\Tests\Fixtures\Models\Widget;
use Rivet\Tests\TestCase;

/**
 * The eight actions of BaseController, over HTTP.
 */
class CrudGenericActionsTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->middleware('api')->group(function ($router) {
            $router->get('widgets', [WidgetController::class, 'list']);
            $router->match(
                ['QUERY'], 'widgets', [WidgetController::class, 'list']
            );
            $router->get('widgets/{uid}', [WidgetController::class, 'show'])
                ->where('uid', '[0-9]+');
            $router->post('widgets', [WidgetController::class, 'add']);
            $router->post('widgets/mass', [WidgetController::class, 'massAdd']);
            $router->put('widgets/{uid}', [WidgetController::class, 'edit'])
                ->where('uid', '[0-9]+');
            $router->put('widgets', [WidgetController::class, 'massEdit']);
            $router->delete('widgets/{uid}', [WidgetController::class, 'remove'])
                ->where('uid', '[0-9]+');
            $router->delete('widgets', [WidgetController::class, 'massRemove']);
        });
    }

    public function test_add_creates_a_record_via_form_post(): void
    {
        $response = $this->post(
            'widgets', ['name' => 'First widget'],
            ['Accept' => 'application/json']
        );

        $response->assertStatus(201);
        $this->assertDatabaseHas('widgets', ['name' => 'First widget']);
    }

    public function test_list_returns_all_records(): void
    {
        Widget::create(['name' => 'Alpha']);
        Widget::create(['name' => 'Beta']);

        $response = $this->getJson('widgets');

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
    }

    public function test_show_returns_a_single_existing_record(): void
    {
        $widget = Widget::create(['name' => 'Gamma']);

        $response = $this->getJson("widgets/{$widget->id}");

        $response->assertStatus(200);
        $response->assertJsonPath('data.name', 'Gamma');
    }

    public function test_show_returns404_for_a_missing_record(): void
    {
        $response = $this->getJson('widgets/999999');

        $response->assertStatus(404);
    }

    public function test_edit_updates_an_existing_record_via_form_put(): void
    {
        $widget = Widget::create(['name' => 'Original']);

        $response = $this->put(
            "widgets/{$widget->id}", ['name' => 'Renamed'],
            ['Accept' => 'application/json']
        );

        $response->assertStatus(200);
        $this->assertSame('Renamed', $widget->fresh()->name);
    }

    public function test_remove_deletes_an_existing_record(): void
    {
        $widget = Widget::create(['name' => 'ToDelete']);

        $response = $this->delete(
            "widgets/{$widget->id}", [], ['Accept' => 'application/json']
        );

        $response->assertStatus(200);
        $this->assertDatabaseMissing('widgets', ['id' => $widget->id]);
    }

    public function test_mass_add_creates_several_records_at_once(): void
    {
        $response = $this->post(
            'widgets/mass', [
                ['name' => 'Mass One'],
                ['name' => 'Mass Two'],
            ],
            ['Accept' => 'application/json']
        );

        $response->assertStatus(201);
        $this->assertDatabaseHas('widgets', ['name' => 'Mass One']);
        $this->assertDatabaseHas('widgets', ['name' => 'Mass Two']);
    }

    public function test_mass_edit_updates_several_records_at_once(): void
    {
        $a = Widget::create(['name' => 'A']);
        $b = Widget::create(['name' => 'B']);

        $response = $this->put(
            'widgets', [
                ['id' => $a->id, 'name' => 'A-renamed'],
                ['id' => $b->id, 'name' => 'B-renamed'],
            ],
            ['Accept' => 'application/json']
        );

        $response->assertStatus(200);
        $this->assertSame('A-renamed', $a->fresh()->name);
        $this->assertSame('B-renamed', $b->fresh()->name);
    }

    public function test_mass_remove_deletes_nothing_without_items_nor_filters(): void
    {
        Widget::create(['name' => 'One']);
        Widget::create(['name' => 'Two']);

        $this->deleteJson('widgets')->assertStatus(200);

        $this->assertSame(2, Widget::count());
    }

    public function test_mass_remove_deletes_the_filtered_items(): void
    {
        Widget::create(['name' => 'One']);
        Widget::create(['name' => 'Two']);

        $this->deleteJson('widgets?filters=name:eq(One)')->assertStatus(200);

        $this->assertSame(['Two'], Widget::pluck('name')->all());
    }

    public function test_list_can_be_filtered_by_name_via_query_string(): void
    {
        Widget::create(['name' => 'Findable Widget']);
        Widget::create(['name' => 'Other']);

        $response = $this->getJson('widgets?filters=name:lk(Findable)');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'Findable Widget');
    }

    /**
     * RFC 10008: the parameters are in the body.
     */
    public function test_list_can_be_filtered_by_name_via_the_query_http_method(): void
    {
        Widget::create(['name' => 'Findable Widget']);
        Widget::create(['name' => 'Other']);

        $response = $this->json('QUERY', 'widgets', [
            'filters' => 'name:lk(Findable)',
        ]);

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'Findable Widget');
    }

    public function test_list_does_not_crash_on_an_empty_sort_parameter(): void
    {
        Widget::create(['name' => 'Solo']);

        $response = $this->getJson('widgets?sort=');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
    }

    /**
     * Both requests share the same repository: Laravel keeps the controller of a route.
     */
    public function test_filtering_one_request_does_not_leak_into_the_next_unfiltered_one(): void
    {
        Widget::create(['name' => 'Match']);
        Widget::create(['name' => 'Match Too']);
        Widget::create(['name' => 'Other']);

        $this->getJson('widgets?filters=name:lk(Match)')
            ->assertJsonCount(2, 'data');

        $this->getJson('widgets')
            ->assertJsonCount(3, 'data');
    }
}
