<?php

return [
    // Ask new users to verify their email.
    'is_mail_checked' => env('MAIL_EMAIL_CHECKED', true),

    // Send a password creation link to users without password.
    'is_forcing_password_creation' => env('MAIL_FORCE_PASSWORD_CREATION', true),

    // Tell users when their password changes.
    'is_confirming_password' => env('MAIL_CONFIRM_PASSWORD', true),

    // Accent color of the email layout.
    'brand_color' => env('MAIL_BRAND_COLOR') ?: '#4f46e5',

    // Time zone of the dates written in the emails.
    'timezone' => env('MAIL_TIMEZONE', 'UTC'),

    // Public URL of a square PNG, displayed above the application name.
    'brand_logo' => env('BRAND_LOGO'),
];
