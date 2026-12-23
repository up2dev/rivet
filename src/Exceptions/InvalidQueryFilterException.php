<?php

namespace Rivet\Exceptions;

use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Rivet\Services\ResponseService;

/**
 * Invalid ?filters=, ?sort= or ?with= parameter, answered as a 400.
 */
class InvalidQueryFilterException extends InvalidArgumentException
{
    public static function malformed(string $condition): self
    {
        return new self("Malformed filter '{$condition}': expected 'key:operator(value)'.");
    }

    public static function unknownBitwise(string $bitwise): self
    {
        return new self("Unknown filter bitwise operator '{$bitwise}'.");
    }

    public static function invalidBetweenValue(string $value): self
    {
        return new self(
            "Invalid 'btw' filter value '{$value}': expected exactly two comma-separated bounds."
        );
    }

    public static function invalidInValue(string $value): self
    {
        return new self(
            "Invalid 'in' filter value '{$value}': expected at least one comma-separated value."
        );
    }

    public static function unknownOperator(string $operator): self
    {
        return new self("Unknown filter operator '{$operator}'.");
    }

    public static function unknownFilterKey(string $key): self
    {
        return new self("Unknown filter key '{$key}'.");
    }

    public static function forbiddenOperator(string $key, string $operator): self
    {
        return new self("Operator '{$operator}' is not allowed on filter key '{$key}'.");
    }

    public static function unknownRelation(string $relation): self
    {
        return new self("Unknown relation '{$relation}'.");
    }

    public static function unknownSortKey(string $key): self
    {
        return new self("Unknown sort key '{$key}'.");
    }

    public function render(): JsonResponse
    {
        return new ResponseService($this->getMessage(), 400)->format();
    }
}
