<?php

namespace Rivet\Support;

/**
 * Links to the frontend used in the emails, in the language of the request
 * (config/frontend.php).
 *
 * To be built before the email is queued: a worker has no request to read the
 * Accept-Language header from.
 */
class FrontendUrl
{
    /**
     * @param  string  $path_key  Key of 'frontend.paths', used as is when not configured
     */
    public static function build(string $path_key, ?string $token = null): string
    {
        $locale = self::resolveLocale();
        $paths = config("frontend.paths.{$path_key}", []);

        return implode('/', array_filter([
            rtrim((string) config('frontend.url'), '/'),
            config('frontend.multi_locale') ? $locale : null,
            $paths[$locale] ?? $paths[config('frontend.default_locale')] ?? $path_key,
            $token,
        ]));
    }

    /**
     * The first supported language of the Accept-Language header.
     */
    public static function resolveLocale(): string
    {
        $header = app()->bound('request') ? (string) request()->header('Accept-Language') : '';

        foreach (explode(',', $header) as $language) {
            $locale = strtolower(substr(trim($language), 0, 2));

            if (in_array($locale, config('frontend.locales'), true)) {
                return $locale;
            }
        }

        return config('frontend.default_locale');
    }
}
