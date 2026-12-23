<?php

namespace Rivet\Listeners;

use Illuminate\Http\Client\Events\RequestSending;
use Rivet\Support\Journal;

class RequestSendingListener
{
    public function handle(RequestSending $event): void
    {
        $id = spl_object_id($event->request->toPsrRequest());

        Journal::record("REQUEST-{$id}-SENDING", $event->request);
    }
}
