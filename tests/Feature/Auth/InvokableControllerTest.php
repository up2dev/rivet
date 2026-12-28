<?php

namespace Rivet\Tests\Feature\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Auth\User;
use Rivet\Support\ApiRoutes;
use Rivet\Tests\Fixtures\Http\Controllers\StatsController;
use Rivet\Tests\TestCase;

class InvokableControllerTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        Route::middleware(['api', 'rivet.auth:sanctum'])->prefix('api')->group(function () {
            Route::get('stats', StatsController::class);
            Route::post('stats', StatsController::class);
            Route::delete('stats', StatsController::class);
            Route::put('stats', StatsController::class)
                ->middleware('dataValidation:stats,rivet.tests.fixtures');
        });
    }

    private function uid(string $method): string
    {
        return collect(ApiRoutes::all())->where('uri', 'api/stats')
            ->first(fn (array $route) => in_array($method, $route['methods']))['uid'];
    }

    private function userWith(string ...$uids): User
    {
        $role = Role::firstOrCreate(['uid' => 'STATS'], ['name' => 'Stats']);
        $role->permissions()->sync(Permission::whereIn('uid', $uids)->pluck('id'));
        $user = $this->createUser();
        $user->roles()->attach($role);

        return $user;
    }

    public function test_each_http_method_has_its_own_permission(): void
    {
        $this->artisan('rivet:permission:sync');

        $read = $this->uid('GET');

        $this->assertStringEndsWith('STATS', $read);
        $this->assertEqualsCanonicalizing(
            [$read, "{$read}_POST", "{$read}_PUT", "{$read}_DELETE"], Permission::pluck('uid')->all()
        );
        $this->assertSame(['POST'], Permission::firstWhere('uid', "{$read}_POST")->routes->sole()['method']);
    }

    public function test_a_controller_without_a_model_has_a_validator(): void
    {
        $this->actingAs($this->createUser(), 'sanctum');

        $this->putJson('/api/stats', ['year' => 2026])->assertOk()->assertJsonPath('data.method', 'PUT');
        $this->putJson('/api/stats', ['year' => 'abc'])->assertBadRequest()
            ->assertJsonStructure(['data' => ['fields' => ['year']]]);
    }

    public function test_reading_does_not_give_the_right_to_write(): void
    {
        $this->artisan('rivet:permission:sync');
        $this->actingAs($this->userWith($this->uid('GET')), 'sanctum');

        $this->getJson('/api/stats')->assertOk()->assertJsonPath('data.method', 'GET');
        $this->postJson('/api/stats')->assertForbidden();
        $this->deleteJson('/api/stats')->assertForbidden();
    }

    public function test_the_existing_permissions_are_renamed_and_keep_their_roles(): void
    {
        $read = $this->uid('GET');
        config(['permissions.additional' => ["{$read}__", "{$read}___INVOKE"], 'permissions.route_exceptions' => ['*']]);
        $this->artisan('rivet:permission:sync');
        Permission::firstWhere('uid', "{$read}__")->update(['name' => 'Read the stats']);
        $this->actingAs($this->userWith("{$read}___INVOKE"), 'sanctum');

        (require __DIR__.'/../../../database/migrations/2026_12_27_000000_rename_invokable_permissions.php')->up();

        $this->assertEqualsCanonicalizing(
            [$read, "{$read}_POST", "{$read}_PUT", "{$read}_DELETE"], Permission::pluck('uid')->all()
        );
        $this->assertSame('Read the stats', Permission::firstWhere('uid', $read)->name);
        $this->assertSame("{$read}_POST", Permission::firstWhere('uid', "{$read}_POST")->name);
        $this->assertSame(3, DB::table('role_permission')->count());

        $this->postJson('/api/stats')->assertOk();
        $this->deleteJson('/api/stats')->assertOk();
    }
}
