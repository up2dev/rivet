<?php

return [
    // Emails queued by each run of SendmailService.
    'max_sent' => env('SENDMAIL_MAX_SENT', 100),
];
