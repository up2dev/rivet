<?php

namespace Rivet\Tests\Feature\Mailing;

use Rivet\Data\Models\Auth\User;
use Rivet\Tests\TestCase;

/**
 * Every email view renders with the data it receives.
 */
class EmailTemplatesTest extends TestCase
{
    private function user(): User
    {
        return User::create([
            'login' => 'jdoe', 'email' => 'jdoe@example.test',
            'email_verified_at' => now(), 'password' => 'Passw0rd!',
        ]);
    }

    public function test_forgot_password_view_renders(): void
    {
        $html = view('rivet::emails.auth.forgot', [
            'user' => $this->user(), 'token' => 'tok123',
            'token_expires_at' => now()->addHour(),
            'url' => 'https://example.com/test-url',
        ])->render();

        $this->assertStringContainsString('https://example.com/test-url', $html);
    }

    public function test_password_creation_view_renders(): void
    {
        $html = view('rivet::emails.auth.password', [
            'user' => $this->user(), 'token' => 'tok456',
            'token_expires_at' => now()->addHour(),
            'url' => 'https://example.com/test-url',
        ])->render();

        $this->assertStringContainsString('https://example.com/test-url', $html);
    }

    public function test_two_factor_code_view_renders(): void
    {
        $html = view('rivet::emails.auth.two_factor_code', [
            'user' => $this->user(), 'code' => '482913',
        ])->render();

        $this->assertStringContainsString('482913', $html);
    }

    public function test_email_validation_view_renders(): void
    {
        $html = view('rivet::emails.user.validate', [
            'user' => $this->user(), 'url' => 'https://front.test/verify-email/tok789',
        ])->render();

        $this->assertStringContainsString('verify-email/tok789', $html);
    }

    public function test_email_validated_view_shows_check_inbox_only_when_password_is_null(): void
    {
        $user = $this->user();

        $html = view('rivet::emails.user.email', ['user' => $user])->render();
        $this->assertStringNotContainsString(
            trans('rivet::mail.email_validated_check_inbox'), $html
        );

        $user->password = null;
        $html = view('rivet::emails.user.email', ['user' => $user])->render();
        $this->assertStringContainsString(
            trans('rivet::mail.email_validated_check_inbox'), $html
        );
    }

    public function test_password_updated_view_renders(): void
    {
        $html = view('rivet::emails.user.password', [
            'user' => $this->user(),
        ])->render();

        $this->assertStringContainsString(
            'Your password has just been changed', $html
        );
    }

    public function test_logins_view_renders_each_login(): void
    {
        $html = view('rivet::emails.user.logins', [
            'logins' => ['jdoe', 'jdoe.pro'],
        ])->render();

        $this->assertStringContainsString('jdoe', $html);
        $this->assertStringContainsString('jdoe.pro', $html);
    }

    public function test_brand_color_is_configurable(): void
    {
        config(['mail.brand_color' => '#ff0000']);

        $html = view('rivet::emails.user.password', [
            'user' => $this->user(),
        ])->render();

        $this->assertStringContainsString('#ff0000', $html);
    }
}
