<?php

namespace Rivet\Exceptions;

use RuntimeException;

/**
 * No class matches the naming convention (see ns_search()).
 */
class ClassResolutionException extends RuntimeException
{
    public static function forTarget(string $from, string $target): self
    {
        return new self(
            "Could not resolve a '{$target}' class from '{$from}' by naming convention. "
            .'Check that the class exists and mirrors Http\\Controllers -> Data\\Repositories '
            .'-> Data\\Models, or pass it explicitly to the constructor.'
        );
    }
}
