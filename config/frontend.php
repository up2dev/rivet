<?php

/*
 * The frontend pages linked in the emails: {url}[/{locale}]/{path}/{token}
 */
return [
    'url' => env('FRONTEND_URL', env('APP_URL', 'http://localhost')),

    'locales' => array_filter(explode(',', (string) env('FRONTEND_LOCALES', 'fr'))),

    // Used when the Accept-Language header matches none of the locales.
    'default_locale' => env('FRONTEND_DEFAULT_LOCALE', 'fr'),

    // Whether the frontend prefixes its URLs with the locale.
    'multi_locale' => (bool) env('FRONTEND_MULTI_LOCALE', false),

    'paths' => [
        // Password creation and password reset share the same page.
        'password' => [
            'fr' => 'mot-de-passe-oublie',
            'en' => 'forgotten-password',
        ],
        'verify-email' => [
            'fr' => 'verify-email',
            'en' => 'verify-email',
        ],
    ],
];
