<?php

namespace Rivet\Tests\Feature\Mailing;

use Rivet\Mail\BaseMail;
use Rivet\Tests\TestCase;

/**
 * The sender and the default subject come from the configuration.
 */
class BaseMailConfigTest extends TestCase
{
    public function test_from_address_comes_from_config_not_env_directly(): void
    {
        config([
            'mail.from.address' => 'configured@example.test',
            'mail.from.name' => 'Configured Sender',
        ]);

        $mail = new BaseMail('rivet::emails.default', []);
        $envelope = $mail->envelope();

        $this->assertSame(
            'configured@example.test', $envelope->from->address
        );
        $this->assertSame('Configured Sender', $envelope->from->name);
    }

    public function test_default_subject_uses_configured_app_name(): void
    {
        config([
            'app.name' => 'My Configured App',
            'mail.from.address' => 'configured@example.test',
            'mail.from.name' => 'Configured Sender',
        ]);

        $mail = new BaseMail('rivet::emails.default', []);
        $envelope = $mail->envelope();

        $this->assertStringContainsString(
            'My Configured App', $envelope->subject
        );
    }
}
