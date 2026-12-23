<?php

return [
    // Items per page without ?limit=. 0 returns everything.
    'limit' => env('PAGINATOR_LIMIT', 12),

    'page' => env('PAGINATOR_PAGE', 1),
];
