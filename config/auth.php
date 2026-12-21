<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option controls the default authentication "guard" and password
    | reset options for your application. You may change these defaults
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard'     => 'web',
        'passwords' => 'users'
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | here which uses session storage and the Eloquent user provider.
    |
    | All authentication drivers have a user provider. This defines how the
    | users are actually retrieved out of your database or other storage
    | mechanisms used by this application to persist your user's data.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver'   => 'session',
            'provider' => 'users'
        ],

        // The package hardcodes 'rivet.auth:sanctum' throughout its own
        // routes/api.php (guard name is not configurable there) -
        // every protected route depends on this guard existing.
        // Sanctum's own install docs ask consuming apps to add this
        // exact entry themselves. Declaring it here too covers the
        // case of using this package standalone/in tests (no host
        // app's config/auth.php at all - our own Testbench harness
        // needed to set this manually before this fix). Note the
        // limit: mergeConfigFrom() does a SHALLOW merge - a host app
        // that already defines its own 'guards' (even an incomplete
        // one missing 'sanctum', which stock Laravel scaffolding
        // always does for 'web') has that whole array win outright,
        // this default won't reach it. This is a safety net for
        // standalone use, not a fix for a host that forgot the guard.
        'sanctum' => [
            'driver'   => 'sanctum',
            'provider' => null
        ]
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication drivers have a user provider. This defines how the
    | users are actually retrieved out of your database or other storage
    | mechanisms used by this application to persist your user's data.
    |
    | If you have multiple user tables or models you may configure multiple
    | sources which represent each model / table. These sources may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env(
                'USER_MODEL', Rivet\Data\Models\Auth\User::class
            ),
        ]

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | You may specify multiple password reset configurations if you have more
    | than one user table or model in the application and you want to have
    | separate password reset settings based on the specific user types.
    |
    | The expire time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_resets',
            'expire' => 60,
            'throttle' => 60
        ]
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the amount of seconds before a password confirmation
    | times out and the user is prompted to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => 10800,

    /*
    |--------------------------------------------------------------------------
    | If the user email validation is mandatory to login
    |--------------------------------------------------------------------------
    */

    'is_mail_locked' => env('AUTH_MAIL_LOCK', false),

    /*
    |--------------------------------------------------------------------------
    | If the user email validation is mandatory to login
    | after email modification
    |--------------------------------------------------------------------------
    */

    'is_mail_relocked' => env('AUTH_MAIL_RELOCK', false),

    /*
    |--------------------------------------------------------------------------
    | Case-sensitive login
    |--------------------------------------------------------------------------
    |
    | When true, AuthController::login() compares the 'login' field
    | as-is. When false (default), it's compared lowercased. Kept as
    | the same IS_LOGIN_KS env var as before, just read through config()
    | now so it still works once `php artisan config:cache` has run.
    |
    */

    'login_case_sensitive' => env('IS_LOGIN_KS', false),

    /*
    |--------------------------------------------------------------------------
    | Token prefix
    |--------------------------------------------------------------------------
    |
    | Prepended to every generated token string (Token::generateTokenString(),
    | used for password reset/creation tokens). Empty by default.
    |
    */

    'token_prefix' => env('TOKENS_PREFIX', ''),

    /*
    |--------------------------------------------------------------------------
    | Password token validity
    |--------------------------------------------------------------------------
    |
    | Minutes a password reset/creation token (see Token model) stays
    | valid before expiring.
    |
    */

    'pwd_token_validity' => env('PWD_TOKEN_VALIDITY', 60),

    /*
    |--------------------------------------------------------------------------
    | Revoke sessions on password reset
    |--------------------------------------------------------------------------
    |
    | When true, setting a password through an emailed link
    | (/api/auth/pwd/{token}) deletes every Sanctum access token of the
    | user: any session opened with the old password is closed.
    |
    */

    'pwd_reset_revokes_sessions' => env('PWD_RESET_REVOKES_SESSIONS', true),

    /*
    |--------------------------------------------------------------------------
    | Login throttle
    |--------------------------------------------------------------------------
    |
    | Login attempts allowed per minute for one login from one IP. Beyond
    | it, POST /api/auth/login answers 429.
    |
    */

    'login_throttle' => env('AUTH_LOGIN_THROTTLE', 5),

];
