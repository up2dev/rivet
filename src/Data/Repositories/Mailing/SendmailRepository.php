<?php

namespace Rivet\Data\Repositories\Mailing;

use Rivet\Data\Repositories\CRUD;

class SendmailRepository extends CRUD
{
    protected $filters = [
        'id' => 'id',
        'from' => 'from',
        'to' => 'to',
        'subject' => 'subject',
        'sent_at' => 'sent_at',
        'is_success' => 'is_success',
    ];
}
