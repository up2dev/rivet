<?php

return [
    // Journal the model events and the outgoing HTTP requests (needs MongoDB).
    'is_logged' => env('IS_LOGGED', false),

    // Report the time spent in SQL in every response. Keeps all the queries in
    // memory: for debugging only.
    'sql_duration' => env('LOGS_SQL_DURATION', false),
];
