<?php

namespace Rivet\Services;

use Illuminate\Database\Eloquent\Collection;
use Rivet\Data\Models\Mailing\Sendmail;
use Rivet\Jobs\ProcessSendmail;

/**
 * Queues the waiting emails, oldest first. To be scheduled by the application.
 */
class SendmailService
{
    protected Collection $emails;

    public function __construct()
    {
        $this->emails = Sendmail::whereNull('sent_at')
            ->oldest()
            ->limit((int) config('sendmail.max_sent'))
            ->get();
    }

    public function getEmails(): Collection
    {
        return $this->emails;
    }

    /**
     * @return int The number of emails queued
     */
    public function send(): int
    {
        foreach ($this->emails as $email) {
            dispatch(new ProcessSendmail($email));
        }

        return $this->emails->count();
    }
}
