<?php

use Rivet\Services\TwoFactor\EmailFactor;
use Rivet\Services\TwoFactor\TotpFactor;

return [
    // Without it, a valid password is enough to log in.
    'enabled' => env('TWO_FACTOR_ENABLED', true),

    // Name displayed by the authenticator apps.
    'issuer' => env('TWO_FACTOR_ISSUER', env('APP_NAME', 'Laravel')),

    // Public URL of a square PNG, for the authenticator apps that support it.
    'logo' => env('BRAND_LOGO'),

    // The class of each method.
    'factors' => [
        'totp' => TotpFactor::class,
        'email' => EmailFactor::class,
    ],

    // Methods offered to the users, among the factors.
    'available_methods' => array_filter(explode(
        ',', (string) env('TWO_FACTOR_AVAILABLE_METHODS', 'totp,email')
    )),

    // Users without a method must enroll one to log in.
    'force_enrollment' => env('TWO_FACTOR_FORCE_ENROLLMENT', false),

    // The roles holding this permission, or listed here, skip two-factor.
    'bypass_permission' => env('TWO_FACTOR_BYPASS_PERMISSION', 'RIVET_BYPASS_2FA'),
    'bypass_roles' => array_filter(explode(
        ',', (string) env('TWO_FACTOR_BYPASS_ROLES', '')
    )),

    // Time to enter the code after the password, in minutes.
    'pending_token_ttl' => env('TWO_FACTOR_PENDING_TOKEN_TTL', 10),

    // Wrong codes accepted before having to log in again.
    'max_attempts' => env('TWO_FACTOR_MAX_ATTEMPTS', 5),

    // Requests per minute on /auth/2fa/*, for one user.
    'throttle' => env('TWO_FACTOR_THROTTLE', 10),

    // Lifetime of an emailed code, in minutes.
    'email_code_ttl' => env('TWO_FACTOR_EMAIL_CODE_TTL', 10),

    // Recovery codes generated with the first method.
    'recovery_codes' => env('TWO_FACTOR_RECOVERY_CODES', 10),
];
