<?php

namespace Rivet\Support;

use Illuminate\Support\Str;

/**
 * Mime types and their extensions, read from a file in Apache's mime.types
 * format ('storage.mimetypes_src').
 */
class MimeTypes
{
    /**
     * @param  string|string[]|null  $filters  Mime types ('image/*') or extensions ('png'),
     *                                         as a list or separated by commas
     * @return array<string, string[]> Extensions by mime type
     */
    public static function get(string|array|null $filters = null): array
    {
        $types = self::all();

        if (is_null($filters)) {
            return $types;
        }

        $filters = array_map(
            fn (string $filter) => Str::lower(trim($filter)),
            is_array($filters) ? $filters : explode(',', $filters)
        );

        return array_filter(
            $types,
            fn (array $extensions, string $type) => Str::is($filters, $type)
                || array_intersect($filters, $extensions) !== [],
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * @return array<string, string[]>
     */
    private static function all(): array
    {
        $types = [];

        foreach (file(config('storage.mimetypes_src'), FILE_IGNORE_NEW_LINES) as $line) {
            if (! Str::startsWith($line, '#') && preg_match_all('/\S+/', $line, $words) && count($words[0]) > 1) {
                $types[array_shift($words[0])] = $words[0];
            }
        }

        ksort($types);

        return $types;
    }
}
