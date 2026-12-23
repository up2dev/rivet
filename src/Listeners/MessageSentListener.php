<?php

namespace Rivet\Listeners;

use Illuminate\Mail\Events\MessageSent;
use Rivet\Data\Models\Mailing\Sendmail;

class MessageSentListener
{
    public function handle(MessageSent $event): void
    {
        $token = $event->message->getHeaders()->getHeaderBody('x-metadata-sendmail-token');

        if (! is_null($token)) {
            Sendmail::firstWhere('token', $token)?->update(['is_success' => true]);
        }
    }
}
