<?php

namespace Rivet\Tests\Feature\Auth;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Rivet\Data\Models\Auth\TwoFactorMethod;
use Rivet\Mail\BaseMail;
use Rivet\Tests\TestCase;

/**
 * Token issuance (login/refresh), login reminder email and the v1.3.0
 * upgrade migrations.
 */
class AuthUpgradeTest extends TestCase
{
    private function migration(string $name): object
    {
        return require __DIR__."/../../../database/migrations/{$name}.php";
    }

    /**
     * Refresh used to ignore 'expiration_override' (login honoured it).
     */
    public function test_refresh_uses_the_same_expiration_as_login(): void
    {
        config(['sanctum.expiration' => 60, 'sanctum.expiration_override' => 5]);

        $this->createUser();

        $login = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->json('data');

        $refresh = $this->withToken($login['token'])
            ->getJson('/api/auth/refresh')->assertStatus(200)->json('data');

        $expected = now()->addMinutes(5)->getTimestamp();

        $this->assertEqualsWithDelta($expected, strtotime($login['expires_at']), 5);
        $this->assertEqualsWithDelta($expected, strtotime($refresh['expires_at']), 5);
        $this->assertSame('jdoe', $refresh['user']['login']);
    }

    public function test_refresh_revokes_the_current_token(): void
    {
        $user = $this->createUser();

        $token = $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->json('data.token');

        $this->withToken($token)->getJson('/api/auth/refresh')->assertStatus(200);

        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_login_prunes_expired_tokens(): void
    {
        $user = $this->createUser();
        $user->createToken('expired', ['*'], now()->subMinute());

        $this->postJson('/api/auth/login', [
            'login' => 'jdoe', 'password' => 'Passw0rd!',
        ])->assertStatus(200);

        $this->assertSame(0, $user->tokens()->where('name', 'expired')->count());
    }

    /**
     * The login reminder used to be sent to MAIL_FROM_ADDRESS.
     */
    public function test_the_login_reminder_is_sent_to_the_requested_address(): void
    {
        $this->createUser();
        Mail::fake();

        $this->postJson('/api/auth/user/login', ['email' => 'JDoe@Example.test'])
            ->assertStatus(200);

        Mail::assertSent(
            BaseMail::class,
            fn ($mail) => $mail->hasTo('jdoe@example.test') && $mail->viewData['logins'] === ['jdoe']
        );
    }

    public function test_no_login_reminder_is_sent_for_an_unknown_address(): void
    {
        Mail::fake();

        $this->postJson('/api/auth/user/login', ['email' => 'nobody@example.test'])
            ->assertStatus(200);

        Mail::assertNothingSent();
    }

    /**
     * Fresh installs no longer create the legacy columns.
     */
    public function test_users_have_no_legacy_password_token_columns(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'pwd_token'));
        $this->assertFalse(Schema::hasColumn('users', 'pwd_token_created_at'));
    }

    /**
     * Older databases still have them: dropped.
     */
    public function test_the_cleanup_migration_drops_legacy_columns(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pwd_token')->nullable();
            $table->timestamp('pwd_token_created_at')->nullable();
        });

        $migration = $this->migration(
            '2026_09_25_000000_drop_legacy_pwd_token_columns_from_users'
        );
        $migration->up();

        $this->assertFalse(Schema::hasColumn('users', 'pwd_token'));
        $this->assertFalse(Schema::hasColumn('users', 'pwd_token_created_at'));

        // Idempotent.
        $migration->up();
        $this->assertTrue(Schema::hasTable('users'));
    }

    /**
     * Secrets stored in clear by v1.2.x are encrypted, once.
     */
    public function test_the_encryption_migration_encrypts_clear_secrets_once(): void
    {
        $user = $this->createUser();

        DB::table('user_two_factor_methods')->insert([
            'user_id' => $user->id, 'method' => 'totp',
            'secret' => 'JBSWY3DPEHPK3PXP', 'confirmed_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration = $this->migration('2026_09_25_000001_encrypt_two_factor_secrets');
        $migration->up();
        $once = DB::table('user_two_factor_methods')->value('secret');
        $migration->up();

        $this->assertSame($once, DB::table('user_two_factor_methods')->value('secret'));
        $this->assertSame('JBSWY3DPEHPK3PXP', Crypt::decryptString($once));
        $this->assertSame('JBSWY3DPEHPK3PXP', TwoFactorMethod::first()->secret);

        $migration->down();
        $this->assertSame(
            'JBSWY3DPEHPK3PXP', DB::table('user_two_factor_methods')->value('secret')
        );
    }
}
