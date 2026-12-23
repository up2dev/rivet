<?php

namespace Rivet\Providers;

use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Rivet\Listeners\MessageSendingListener;
use Rivet\Listeners\MessageSentListener;
use Rivet\Listeners\RequestSendingListener;
use Rivet\Listeners\RequestSentListener;

class EventServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(MessageSending::class, MessageSendingListener::class);
        Event::listen(MessageSent::class, MessageSentListener::class);
        Event::listen(RequestSending::class, RequestSendingListener::class);
        Event::listen(ResponseReceived::class, RequestSentListener::class);
    }
}
