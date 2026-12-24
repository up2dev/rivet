<?php

namespace Rivet\Tests\Feature\Auth;

use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Auth\TwoFactorMethod;
use Rivet\Data\Models\Auth\User;
use Rivet\Data\Models\Dictionaries\Types\PermissionType;
use Rivet\Mail\BaseMail;
use Rivet\Tests\Support\HostUser;
use Rivet\Tests\TestCase;

/**
 * Two-factor authentication, from enrollment to login.
 */
class TwoFactorTest extends TestCase
{
    private function sentEmailCode(): string
    {
        return (string) Mail::sent(BaseMail::class)->last()->viewData['code'];
    }

    public function test_login_with_no_two_factor_proceeds_normally(): void
    {
        $this->createUser();

        $response = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ]);

        $response->assertStatus(200);
        $this->assertArrayHasKey('token', $response->json('data'));
    }

    public function test_the_totp_uri_contains_the_logo_only_when_configured(): void
    {
        $user = $this->createUser();
        $uri = fn () => $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/2fa/totp/setup')->json('data.qr_uri');

        $this->assertStringNotContainsString('image=', $uri());

        config(['two_factor.logo' => 'https://api.test/logo.png']);

        $this->assertStringEndsWith('&image=https%3A%2F%2Fapi.test%2Flogo.png', $uri());
    }

    public function test_totp_setup_then_confirm_activates_the_method(): void
    {
        $user = $this->createUser();

        $setup = $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/2fa/totp/setup')->json('data');

        $this->assertNotEmpty($setup['secret']);
        $this->assertStringContainsString('otpauth://', $setup['qr_uri']);

        $code = (new Google2FA)->getCurrentOtp($setup['secret']);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/2fa/totp/confirm', ['code' => $code]);

        $response->assertStatus(200);
        $this->assertNotNull(
            TwoFactorMethod::where('user_id', $user->id)
                ->where('method', 'totp')->first()->confirmed_at
        );
    }

    /**
     * Uses a real bearer token: actingAs() would set the default guard, and hide a
     * route that forgets to name the 'sanctum' one.
     */
    public function test_self_service_setup_authenticates_with_a_real_bearer_token(): void
    {
        $this->createUser();

        $token = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->json('data.token');

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/2fa/totp/setup');

        $response->assertStatus(200);
        $this->assertNotEmpty($response->json('data.secret'));
    }

    public function test_totp_confirm_rejects_a_wrong_code(): void
    {
        $user = $this->createUser();

        $this->actingAs($user, 'sanctum')->postJson('/api/auth/2fa/totp/setup');

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/2fa/totp/confirm', ['code' => '000000']);

        $response->assertStatus(400);
        $this->assertNull(
            TwoFactorMethod::where('user_id', $user->id)
                ->where('method', 'totp')->first()->confirmed_at
        );
    }

    public function test_login_with_confirmed_totp_returns_a_pending_verify_token(): void
    {
        $user = $this->createUser();
        $secret = (new Google2FA)->generateSecretKey();

        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => 'totp',
            'secret' => $secret, 'confirmed_at' => now(),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ]);

        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertSame('verify', $data['intent']);
        $this->assertSame(['totp'], $data['methods']);
        $this->assertNotEmpty($data['pending_token']);
        $this->assertArrayNotHasKey('token', $data);
    }

    public function test_verifying_with_the_correct_code_completes_login(): void
    {
        $user = $this->createUser();
        $secret = (new Google2FA)->generateSecretKey();

        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => 'totp',
            'secret' => $secret, 'confirmed_at' => now(),
        ]);

        $pending = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->json('data');

        $code = (new Google2FA)->getCurrentOtp($secret);

        $response = $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $pending['pending_token'],
            'method' => 'totp',
            'code' => $code,
        ]);

        $response->assertStatus(200);
        $this->assertArrayHasKey('token', $response->json('data'));
    }

    public function test_a_pending_token_cannot_be_reused_after_verification(): void
    {
        $user = $this->createUser();
        $secret = (new Google2FA)->generateSecretKey();

        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => 'totp',
            'secret' => $secret, 'confirmed_at' => now(),
        ]);

        $pending = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->json('data');

        $code = (new Google2FA)->getCurrentOtp($secret);

        $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $pending['pending_token'],
            'method' => 'totp', 'code' => $code,
        ])->assertStatus(200);

        $response = $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $pending['pending_token'],
            'method' => 'totp', 'code' => $code,
        ]);

        $response->assertStatus(401);
    }

    public function test_verify_eager_loads_requested_relations(): void
    {
        $user = $this->createUser();
        $secret = (new Google2FA)->generateSecretKey();

        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => 'totp',
            'secret' => $secret, 'confirmed_at' => now(),
        ]);

        $role = Role::create(['uid' => 'MEMBER', 'name' => 'Member']);
        $user->roles()->attach($role->id);

        $pending = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->json('data');

        $code = (new Google2FA)->getCurrentOtp($secret);

        $response = $this->postJson('/api/auth/2fa/verify?with=roles', [
            'pending_token' => $pending['pending_token'],
            'method' => 'totp',
            'code' => $code,
        ]);

        $response->assertStatus(200);
        $this->assertArrayHasKey('roles', $response->json('data.user'));
        $this->assertSame('MEMBER', $response->json('data.user.roles.0.uid'));
    }

    /**
     * The user must come from crud.user_model: HostUser is recognised by its
     * 'is_host_user' attribute.
     */
    public function test_verify_resolves_the_configured_user_model(): void
    {
        config(['crud.user_model' => HostUser::class]);

        $user = $this->createUser();
        $secret = (new Google2FA)->generateSecretKey();

        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => 'totp',
            'secret' => $secret, 'confirmed_at' => now(),
        ]);

        $pending = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->json('data');

        $code = (new Google2FA)->getCurrentOtp($secret);

        $response = $this->postJson('/api/auth/2fa/verify', [
            'pending_token' => $pending['pending_token'],
            'method' => 'totp',
            'code' => $code,
        ]);

        $response->assertStatus(200);
        $this->assertTrue($response->json('data.user.is_host_user'));
    }

    public function test_forced_enrollment_gates_login_when_no_method_is_confirmed(): void
    {
        config(['two_factor.force_enrollment' => true]);
        $this->createUser();

        $response = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ]);

        $data = $response->json('data');

        $this->assertSame('enroll', $data['intent']);
        $this->assertArrayNotHasKey('token', $data);
    }

    public function test_confirming_enrollment_via_a_pending_token_completes_login(): void
    {
        config(['two_factor.force_enrollment' => true]);
        $user = $this->createUser();

        $pending = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->json('data');

        $setup = $this->postJson('/api/auth/2fa/totp/setup', [
            'pending_token' => $pending['pending_token'],
        ])->json('data');

        $code = (new Google2FA)->getCurrentOtp($setup['secret']);

        $response = $this->postJson('/api/auth/2fa/totp/confirm', [
            'pending_token' => $pending['pending_token'],
            'code' => $code,
        ]);

        $response->assertStatus(200);
        $this->assertArrayHasKey('token', $response->json('data'));
    }

    public function test_bypass_permission_skips_forced_enrollment(): void
    {
        config(['two_factor.force_enrollment' => true]);

        $type = PermissionType::create(['uid' => 'ENDPOINT', 'name' => 'Endpoint']);
        $permission = Permission::create([
            'uid' => 'RIVET_BYPASS_2FA', 'name' => 'RIVET_BYPASS_2FA',
            'permission_type_id' => $type->id,
        ]);
        $role = Role::create(['uid' => 'EXEMPT', 'name' => 'Exempt']);
        $role->permissions()->attach($permission->id);

        $user = $this->createUser();
        $user->roles()->attach($role->id);

        $response = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ]);

        $this->assertArrayHasKey('token', $response->json('data'));
    }

    public function test_disabling_a_method_requires_full_authentication(): void
    {
        $user = $this->createUser();
        $secret = (new Google2FA)->generateSecretKey();

        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => 'totp',
            'secret' => $secret, 'confirmed_at' => now(),
        ]);

        $pending = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->json('data');

        $response = $this->deleteJson('/api/auth/2fa/totp', [
            'pending_token' => $pending['pending_token'],
        ]);

        $response->assertStatus(401);
        $this->assertNotNull(
            TwoFactorMethod::where('user_id', $user->id)
                ->where('method', 'totp')->first()->confirmed_at
        );
    }

    public function test_methods_lists_configured_available_and_users_confirmed_methods(): void
    {
        config(['two_factor.available_methods' => ['totp', 'email']]);
        $user = $this->createUser();
        $secret = (new Google2FA)->generateSecretKey();

        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => 'totp',
            'secret' => $secret, 'confirmed_at' => now(),
        ]);
        // Started, never confirmed: not listed in 'enabled'.
        TwoFactorMethod::create([
            'user_id' => $user->id, 'method' => 'email',
            'secret' => null, 'confirmed_at' => null,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/auth/2fa/methods');

        $response->assertStatus(200);
        $this->assertSame(['totp', 'email'], $response->json('data.available'));
        $this->assertSame(['totp'], $response->json('data.enabled'));
    }

    public function test_methods_requires_full_authentication(): void
    {
        $this->createUser();

        $response = $this->getJson('/api/auth/2fa/methods');

        $response->assertStatus(401);
    }

    public function test_forced_enrollment_lists_configured_available_methods(): void
    {
        config([
            'two_factor.force_enrollment' => true,
            'two_factor.available_methods' => ['totp'],
        ]);
        $this->createUser();

        $response = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ]);

        $this->assertSame(['totp'], $response->json('data.methods'));
    }

    public function test_setup_rejects_a_method_not_in_available_methods(): void
    {
        config(['two_factor.available_methods' => ['email']]);
        $user = $this->createUser();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/2fa/totp/setup');

        $response->assertStatus(404);
    }

    public function test_enabling_email_sends_a_code_and_confirming_activates_it(): void
    {
        Mail::fake();

        $user = $this->createUser();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/2fa/email/enable')->assertStatus(200);

        Mail::assertSent(BaseMail::class);

        // Only a hash is cached: read the code from the sent email.
        $code = $this->sentEmailCode();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/2fa/email/confirm', ['code' => $code]);

        $response->assertStatus(200);
        $this->assertNotNull(
            TwoFactorMethod::where('user_id', $user->id)
                ->where('method', 'email')->first()->confirmed_at
        );
    }
}
