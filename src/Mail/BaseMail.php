<?php

namespace Rivet\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Rivet\Data\Models\Mailing\Sendmail;

/**
 * Every email of the package: a Blade view and its data.
 *
 * These attributes also configure the email itself: 'subject', 'from_address',
 * 'from_name', 'to_addresses' ([ [ 'email' => ..., 'name' => ... ] ]), 'user'
 * (default recipient) and 'sendmail_token'.
 */
class BaseMail extends Mailable
{
    use Queueable, SerializesModels;

    protected string $template;

    protected string $sendmail_token;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(string $template, array $attributes = [])
    {
        $user = $attributes['user'] ?? auth()->user();

        $this->template = $template;
        $this->sendmail_token = $attributes['sendmail_token'] ?? Sendmail::tokenize();
        $this->viewData = $attributes + [
            'user' => $user,
            'subject' => trans('rivet::mail.subject_default', ['app' => config('app.name')]),
            'lproc' => config('logs.process'),
            'from_address' => config('mail.from.address'),
            'from_name' => config('mail.from.name'),
            'to_addresses' => [[
                'email' => $user->email ?? config('mail.from.address'),
                'name' => $user->login ?? config('mail.from.name'),
            ]],
        ];
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->viewData['from_address'], $this->viewData['from_name']),
            to: array_map(
                fn (array $address) => new Address($address['email'], $address['name']),
                $this->viewData['to_addresses']
            ),
            subject: $this->viewData['subject'],
            metadata: ['sendmail-token' => $this->sendmail_token]
        );
    }

    public function content(): Content
    {
        return new Content(view: $this->template);
    }
}
