<?php

namespace Rivet\Tests\Feature\Console;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Auth\User;
use Rivet\Http\Controllers\Auth\RoleController;
use Rivet\Tests\TestCase;

class RightsCommandsTest extends TestCase
{
    public function test_permissions_are_registered_once_for_the_routes_not_excluded(): void
    {
        Route::prefix('api/role')->middleware('rivet.auth:sanctum')->controller(RoleController::class)->group(function () {
            Route::get('/', 'list');
            Route::get('{uid}', 'show');
            Route::put('{uid}', 'edit');
        });
        config(['permissions.additional' => ['EXPORT']]);

        $this->artisan('rivet:permission:sync')->assertSuccessful();
        $this->artisan('rivet:permission:sync')->assertSuccessful();

        $this->assertEqualsCanonicalizing(
            ['RAR_AUTHROLE', 'RAR_AUTHROLE_EDIT', 'EXPORT'],
            Permission::pluck('uid')->all()
        );
        $this->assertSame(['api/role/{uid}'], Permission::firstWhere('uid', 'RAR_AUTHROLE_EDIT')->routes->pluck('uri')->all());
        $this->assertSame(
            ['api/role', 'api/role/{uid}'],
            Permission::firstWhere('uid', 'RAR_AUTHROLE')->routes->pluck('uri')->all()
        );
    }

    public function test_a_role_can_receive_every_permission_except_the_two_factor_bypass(): void
    {
        config(['permissions.additional' => ['EXPORT', 'RIVET_BYPASS_2FA']]);
        $this->artisan('rivet:permission:sync');

        $this->artisan('rivet:role:create', ['uid' => 'ADMIN', 'name' => 'Admin', '--all-permissions' => true])
            ->assertSuccessful();
        $this->artisan('rivet:role:create', ['uid' => 'ADMIN', 'name' => 'Admin'])->assertFailed();

        $permissions = Role::firstWhere('uid', 'ADMIN')->permissions->pluck('uid');
        $this->assertContains('EXPORT', $permissions);
        $this->assertNotContains('RIVET_BYPASS_2FA', $permissions);
    }

    public function test_a_user_is_created_with_its_role(): void
    {
        Role::create(['uid' => 'ADMIN', 'name' => 'Admin']);

        $this->artisan('rivet:user:create', ['email' => 'a@example.test', 'role' => 'ADMIN'])
            ->expectsQuestion('Password', 'secret')->assertSuccessful();
        $this->artisan('rivet:user:create', ['email' => 'a@example.test', 'role' => 'ADMIN', '--password' => 'x'])
            ->assertFailed();
        $this->artisan('rivet:user:create', ['email' => 'b@example.test', 'role' => 'NONE', '--password' => 'x'])
            ->assertFailed();

        $user = User::sole();
        $this->assertTrue(Hash::check('secret', $user->password));
        $this->assertSame(['ADMIN'], $user->roles->pluck('uid')->all());
    }

    public function test_a_failing_line_does_not_stop_the_import(): void
    {
        Role::create(['uid' => 'ADMIN', 'name' => 'Admin']);
        $path = tempnam(sys_get_temp_dir(), 'users');
        file_put_contents($path, implode("\n", [
            'email;name;surname;roleuid;password',
            'a@example.test;A;A;NONE;secret',
            'b@example.test;B;B;ADMIN;secret',
            '',
        ]));

        $this->artisan('rivet:user:import', ['file' => $path])->assertFailed();

        $this->assertSame(['b@example.test'], User::pluck('email')->all());
        unlink($path);
    }
}
