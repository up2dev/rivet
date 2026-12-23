<?php

return [
    // Refuse the login of users whose email is not verified.
    'is_mail_locked' => env('AUTH_MAIL_LOCK', false),

    // A changed email must be verified again.
    'is_mail_relocked' => env('AUTH_MAIL_RELOCK', false),

    'login_case_sensitive' => env('IS_LOGIN_KS', false),

    // Login attempts per minute, for one login from one IP.
    'login_throttle' => env('AUTH_LOGIN_THROTTLE', 5),

    // Prefix of the tokens sent by email.
    'token_prefix' => env('TOKENS_PREFIX', ''),

    // Lifetime of a password link, in minutes.
    'pwd_token_validity' => env('PWD_TOKEN_VALIDITY', 60),

    // Close every session once the password is set from an emailed link.
    'pwd_reset_revokes_sessions' => env('PWD_RESET_REVOKES_SESSIONS', true),
];
