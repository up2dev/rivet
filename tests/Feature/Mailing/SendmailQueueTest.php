<?php

namespace Rivet\Tests\Feature\Mailing;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Rivet\Data\Models\Mailing\Sendmail;
use Rivet\Jobs\ProcessSendmail;
use Rivet\Mail\BaseMail;
use Rivet\Services\SendmailService;
use Rivet\Tests\TestCase;

/**
 * SendmailService queues the waiting emails, ProcessSendmail sends them.
 */
class SendmailQueueTest extends TestCase
{
    public function test_pending_emails_are_enqueued_as_jobs(): void
    {
        Bus::fake();

        $pending = $this->createPendingSendmail();

        $enqueued = (new SendmailService)->send();

        $this->assertSame(1, $enqueued);
        Bus::assertDispatched(ProcessSendmail::class, 1);
        Bus::assertDispatched(
            ProcessSendmail::class,
            fn ($job) => $job->mail->id === $pending->id
        );
    }

    public function test_already_sent_emails_are_not_enqueued_again(): void
    {
        Bus::fake();

        Sendmail::create([
            'token' => Sendmail::tokenize(),
            'from' => 'noreply@example.test',
            'to' => 'user@example.test',
            'subject' => 'Already sent',
            'content' => 'Rendered body',
            'sent_at' => now(),
            'is_success' => true,
        ]);

        $enqueued = (new SendmailService)->send();

        $this->assertSame(0, $enqueued);
        Bus::assertNotDispatched(ProcessSendmail::class);
    }

    public function test_processing_the_job_sends_the_mail_and_marks_the_row_as_sent(): void
    {
        Mail::fake();

        $pending = $this->createPendingSendmail();

        (new ProcessSendmail($pending))->handle();

        Mail::assertSent(BaseMail::class);
        $this->assertNotNull($pending->fresh()->sent_at);
    }

    private function createPendingSendmail(): Sendmail
    {
        return Sendmail::create([
            'token' => Sendmail::tokenize(),
            'from' => 'noreply@example.test',
            'to' => 'user@example.test',
            'subject' => 'Pending',
            'content' => [
                'template' => 'rivet::emails.default',
                'attributes' => [],
            ],
        ]);
    }
}
