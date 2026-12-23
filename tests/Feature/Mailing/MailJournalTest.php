<?php

namespace Rivet\Tests\Feature\Mailing;

use Illuminate\Support\Facades\Mail;
use Rivet\Data\Models\Mailing\Sendmail;
use Rivet\Mail\BaseMail;
use Rivet\Services\SendmailService;
use Rivet\Tests\TestCase;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * Really sends the emails, through the 'array' and 'smtp' mailers.
 */
class MailJournalTest extends TestCase
{
    public function test_a_sent_email_is_journaled(): void
    {
        config(['mail.default' => 'array']);

        Mail::send(new BaseMail('rivet::emails.user.logins', [
            'logins' => ['jdoe'],
            'to_addresses' => [['email' => 'to@example.test', 'name' => 'To']],
            'subject' => 'Logins',
        ]));

        $mail = Sendmail::sole();
        $this->assertTrue($mail->is_success);
        $this->assertSame('Logins', $mail->subject);
        $this->assertSame([['address' => 'to@example.test', 'name' => 'To']], $mail->to);
        $this->assertStringContainsString('jdoe', $mail->content);
    }

    public function test_an_email_that_could_not_be_sent_is_marked_as_failed(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        try {
            Mail::send(new BaseMail('rivet::emails.user.logins', ['logins' => ['jdoe']]));
            $this->fail('The email should not be sent.');
        } catch (TransportException) {
            $this->assertFalse(Sendmail::sole()->is_success);
        }
    }

    public function test_a_waiting_email_is_sent_with_its_own_subject_and_recipients(): void
    {
        config(['mail.default' => 'array', 'queue.default' => 'sync']);
        Sendmail::create([
            'from' => ['email' => 'from@example.test', 'name' => 'From'],
            'to' => [['email' => 'to@example.test', 'name' => 'To']],
            'subject' => 'Waiting',
            'content' => ['template' => 'rivet::emails.user.logins', 'attributes' => ['logins' => ['jdoe']]],
        ]);

        $this->assertSame(1, (new SendmailService)->send());

        $message = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('Waiting', $message->getSubject());
        $this->assertSame('to@example.test', $message->getTo()[0]->getAddress());
        $this->assertTrue(Sendmail::sole()->is_success);
        $this->assertSame(0, (new SendmailService)->send());
    }
}
