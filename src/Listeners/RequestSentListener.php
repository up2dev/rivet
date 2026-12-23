<?php

namespace Rivet\Listeners;

use Illuminate\Http\Client\Events\ResponseReceived;
use Rivet\Support\Journal;

class RequestSentListener
{
    public function handle(ResponseReceived $event): void
    {
        $id = spl_object_id($event->request->toPsrRequest());

        Journal::record("REQUEST-{$id}-SENT", $event->response);
    }
}
