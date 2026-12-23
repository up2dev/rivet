<?php

namespace Rivet\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Rivet\Data\QueryContext;
use Rivet\Exceptions\InvalidQueryFilterException;

/**
 * Parses ?filters=, ?sort=, ?with= and ?distinct= into the request's
 * QueryContext, and applies ?page= and ?limit= to the paginator config.
 *
 * The parameters may also come from the body (HTTP QUERY method, RFC 10008).
 */
class QueryStringToConfig
{
    public function handle(Request $request, Closure $next): mixed
    {
        $context = new QueryContext;

        foreach (['page', 'limit'] as $key) {
            if (! is_null($request->input($key))) {
                config(["paginator.{$key}" => (int) $request->input($key)]);
            }
        }

        $context->distinct = (bool) (int) $request->input('distinct', config('query.distinct'));
        $context->orderBy = $this->parseSort((string) $request->input('sort'));
        $context->conditions = $this->parseFilters((string) $request->input('filters'));
        $context->relations = array_values(array_filter(
            explode(':', (string) $request->input('with'))
        ));

        $request->attributes->set('query_context', $context);

        return $next($request);
    }

    /**
     * 'name.asc,author.name.desc' => [ [ 'attribute' => [ 'name' ], 'order' => 'asc' ], ... ]
     */
    private function parseSort(string $sort): array
    {
        $orders = [];

        foreach (array_filter(explode(',', $sort)) as $attribute) {
            $attribute = explode('.', $attribute);
            $order = 'asc';

            if (in_array(strtolower(end($attribute)), ['asc', 'desc'])) {
                $order = strtolower(array_pop($attribute));
            }

            $orders[] = ['attribute' => $attribute, 'order' => $order];
        }

        return $orders;
    }

    /**
     * Turn a filters string into nested conditions: each top-level [group]
     * is parsed recursively, the text around it is a flat list of conditions.
     */
    private function parseFilters(string $filters): array
    {
        if ($filters === '') {
            return [];
        }

        $conditions = [];
        $offset = 0;

        foreach ($this->findGroups($filters) as [$opening, $closing]) {
            // Drop the "|n|" or "|u|" that precedes the bracket.
            $before = substr($filters, $offset, max(0, $opening - 3 - $offset));

            if ($before !== '') {
                $conditions = array_merge($conditions, $this->parseConditions($before));
            }

            $conditions[] = [
                'bitwise' => $opening === 0 ? 'n' : $filters[$opening - 2],
                'conditions' => $this->parseFilters(
                    substr($filters, $opening + 1, $closing - $opening - 1)
                ),
            ];
            $offset = $closing + 1;
        }

        $after = substr($filters, $offset);

        return $after === ''
            ? $conditions
            : array_merge($conditions, $this->parseConditions($after));
    }

    /**
     * Positions of the top-level brackets, nested ones ignored.
     *
     * @return array<int, array{int, int}>
     */
    private function findGroups(string $filters): array
    {
        $groups = [];
        $depth = 0;
        $opening = 0;

        foreach (str_split($filters) as $position => $char) {
            if ($char === '[' && $depth++ === 0) {
                $opening = $position;
            } elseif ($char === ']' && $depth > 0 && --$depth === 0) {
                $groups[] = [$opening, $position];
            }
        }

        return $groups;
    }

    /**
     * 'name:lk(foo)|u|id:eq(1)' => one entry per condition.
     */
    private function parseConditions(string $filters): array
    {
        $conditions = [];
        $parts = preg_split('/\|(u|n|\\\)\|/', $filters, -1, PREG_SPLIT_DELIM_CAPTURE);

        // $parts alternates conditions and the operators between them.
        for ($i = 0; $i < count($parts); $i += 2) {
            if ($parts[$i] === '') {
                continue;
            }

            if (! preg_match('/^(.*?):(.*?)\((.*)\)$/s', $parts[$i], $match)) {
                throw InvalidQueryFilterException::malformed($parts[$i]);
            }

            $conditions[] = [
                'bitwise' => $i === 0 ? 'n' : $parts[$i - 1],
                'target' => $match[1],
                'operator' => $match[2],
                'value' => $match[3],
            ];
        }

        return $conditions;
    }
}
