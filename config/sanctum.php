<?php

return [
    // Lifetime of the access tokens in minutes, unlimited when null. Takes
    // precedence over Sanctum's own 'expiration'.
    'expiration_override' => env('SANCTUM_TOKEN_EXPIRATION_OVERRIDE'),
];
