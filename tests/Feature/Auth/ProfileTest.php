<?php

namespace Rivet\Tests\Feature\Auth;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Rivet\Data\Models\Auth\Role;
use Rivet\Data\Models\Auth\User;
use Rivet\Mail\BaseMail;
use Rivet\Tests\TestCase;

class ProfileTest extends TestCase
{
    public function test_a_user_cannot_change_the_protected_fields_of_their_profile(): void
    {
        $user = $this->createUser();
        $verified_at = $user->email_verified_at;
        Role::create(['uid' => 'ADMIN', 'name' => 'Admin']);

        $this->actingAs($user, 'sanctum')->putJson('/api/auth', [
            'login' => 'john',
            'email' => 'jdoe@example.test',
            'password' => 'stolen',
            'email_verified_at' => '2020-01-01 00:00:00',
            'roles' => [['uid' => 'ADMIN']],
        ])->assertOk()->assertJsonPath('data.login', 'john');

        $user = $user->fresh();
        $this->assertTrue(Hash::check('Passw0rd!', $user->password));
        $this->assertSame($verified_at->timestamp, $user->email_verified_at->timestamp);
        $this->assertSame(0, $user->roles()->count());
    }

    public function test_a_new_user_must_verify_their_email(): void
    {
        Mail::fake();
        $user = User::create(['login' => 'new', 'email' => 'new@example.test', 'password' => 'x']);

        $this->assertNull($user->email_verified_at);
        $this->assertSame([trans('rivet::mail.subject_user_validate')], $this->sentSubjects());

        $this->getJson("/api/auth/user/email/{$user->email_token}")->assertOk();

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNull($user->fresh()->email_token);
        $this->assertContains(trans('rivet::mail.subject_user_validates'), $this->sentSubjects());
    }

    public function test_without_verification_a_new_user_is_verified_silently(): void
    {
        config(['mail.is_mail_checked' => false]);
        Mail::fake();

        $user = User::create(['login' => 'new', 'email' => 'new@example.test', 'password' => 'x']);

        $this->assertNotNull($user->email_verified_at);
        Mail::assertNothingSent();
    }

    public function test_a_changed_email_must_be_verified_again(): void
    {
        config(['auth.is_mail_relocked' => true]);
        $user = $this->createUser();

        $user->update(['email' => 'changed@example.test']);

        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame([trans('rivet::mail.subject_user_validate')], $this->sentSubjects());
    }

    public function test_changing_the_password_is_confirmed_by_email(): void
    {
        $user = $this->createUser();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/auth/pwd/renew', [
            'password' => 'Passw0rd!', 'new_password' => 'N3wPass!', 'new_password_confirmation' => 'N3wPass!',
        ])->assertOk();

        $this->assertTrue(Hash::check('N3wPass!', $user->fresh()->password));
        $this->assertSame([trans('rivet::mail.subject_user_password')], $this->sentSubjects());
    }

    private function sentSubjects(): array
    {
        return Mail::sent(BaseMail::class)
            ->map(fn (BaseMail $mail) => $mail->viewData['subject'])->values()->all();
    }
}
