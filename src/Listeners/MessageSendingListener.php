<?php

namespace Rivet\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Rivet\Data\Models\Mailing\Sendmail;
use Symfony\Component\Mime\Part\AbstractPart;
use Symfony\Component\Mime\Part\Multipart\MixedPart;
use Symfony\Component\Mime\Part\TextPart;

/**
 * Logs every BaseMail in Sendmail, as failed until MessageSentListener
 * confirms it was sent.
 */
class MessageSendingListener
{
    public function handle(MessageSending $event): void
    {
        $message = $event->message;
        $token = $message->getHeaders()->getHeaderBody('x-metadata-sendmail-token');

        if (is_null($token)) {
            return;
        }

        $mail = Sendmail::firstOrNew(['token' => $token]);

        if (! $mail->exists) {
            $mail->fill([
                'from' => $message->getFrom(),
                'to' => $message->getTo(),
                'subject' => $message->getSubject(),
            ]);
        }

        $mail->fill([
            'content' => $this->findText($message->getBody()),
            'sent_at' => now(),
            'is_success' => false,
        ])->save();
    }

    private function findText(AbstractPart $body): string
    {
        // With attachments, the text is one of the parts.
        if ($body instanceof MixedPart) {
            foreach ($body->getParts() as $part) {
                if ($part instanceof TextPart) {
                    return $part->getBody();
                }
            }
        }

        return $body instanceof TextPart ? $body->getBody() : $body->bodyToString();
    }
}
