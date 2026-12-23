<?php

namespace Rivet\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Rivet\Data\Models\Mailing\Sendmail;

class ProcessSendmail implements ShouldQueue
{
    use Queueable;

    public function __construct(public Sendmail $mail) {}

    public function handle(): void
    {
        $this->mail->send();
    }
}
