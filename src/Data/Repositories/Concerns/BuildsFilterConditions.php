<?php

namespace Rivet\Data\Repositories\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Rivet\Data\Repositories\CRUD;
use Rivet\Exceptions\InvalidQueryFilterException;

/**
 * ?filters=: turns the parsed conditions into WHERE clauses, limited to the
 * keys declared in the repository's $filters.
 */
trait BuildsFilterConditions
{
    private const PREFIXES = ['n' => 'where', 'u' => 'orWhere'];

    private const OPERATORS = [
        'eq' => '=', 'neq' => '<>', 'gt' => '>', 'lt' => '<',
        'gte' => '>=', 'lte' => '<=', 'lk' => 'LIKE', 'nlk' => 'NOT LIKE',
        'ilk' => 'LIKE', 'nilk' => 'NOT LIKE',
    ];

    /**
     * @throws InvalidQueryFilterException If a condition is invalid
     */
    private function addConditions(Builder $query, array $conditions): void
    {
        foreach ($conditions as $condition) {
            $method = self::PREFIXES[$condition['bitwise']]
                ?? throw InvalidQueryFilterException::unknownBitwise($condition['bitwise']);

            if (array_key_exists('conditions', $condition)) {
                $query->$method(
                    fn (Builder $group) => $this->addConditions($group, $condition['conditions'])
                );

                continue;
            }

            $this->addCondition(
                $query,
                $method,
                explode('.', $condition['target']),
                $condition['operator'],
                $condition['value'],
                $this
            );
        }
    }

    /**
     * @param  string[]  $path  Filter keys: relations to go through, then the column
     */
    private function addCondition(
        Builder $query, string $method, array $path, string $operator, string $value, CRUD $repo
    ): void {
        $key = array_shift($path)
            ?? throw InvalidQueryFilterException::unknownFilterKey('');
        $filter = $repo->resolveFilter($key, $operator);

        if (is_array($filter)) {
            $this->addCondition(
                $query, $method, $path, $operator, $value, $this->addJoin($filter, $repo, $key)
            );

            return;
        }

        if ($this->usesMongo()) {
            $value = $this->castForMongo($key, $operator, $value);
        } elseif (Schema::hasColumn($repo->getTable(), $filter)) {
            $filter = ($repo->getAlias() ?? $repo->getTable()).".{$filter}";
        }

        $this->applyOperator($query, $method, $filter, $operator, $value);
    }

    private function applyOperator(
        Builder $query, string $method, string $column, string $operator, mixed $value
    ): void {
        match ($operator) {
            'btw', 'nbtw' => $query->{$method.($operator === 'btw' ? 'Between' : 'NotBetween')}(
                $column, $this->parseBounds($value)
            ),
            'in', 'nin' => $query->{$method.($operator === 'in' ? 'In' : 'NotIn')}(
                $column, $this->parseList($value)
            ),
            'n', 'nn' => $query->{$method.($operator === 'n' ? 'Null' : 'NotNull')}($column),
            'ist', 'isf' => $query->$method($column, '=', $operator === 'ist'),
            'lk', 'nlk' => $query->$method($column, self::OPERATORS[$operator], "%{$value}%"),
            'ilk', 'nilk' => $query->$method(
                DB::raw("LOWER({$column})"), self::OPERATORS[$operator], '%'.Str::lower($value).'%'
            ),
            default => $query->$method(
                $column,
                self::OPERATORS[$operator]
                    ?? throw InvalidQueryFilterException::unknownOperator($operator),
                $value
            ),
        };
    }

    /**
     * @return array{string, string}
     */
    private function parseBounds(string $value): array
    {
        $bounds = explode(',', $value);

        return count($bounds) === 2
            ? $bounds
            : throw InvalidQueryFilterException::invalidBetweenValue($value);
    }

    /**
     * @return string[]
     */
    private function parseList(string $value): array
    {
        return $value === ''
            ? throw InvalidQueryFilterException::invalidInValue($value)
            : explode(',', $value);
    }

    /**
     * Mongo compares typed values: dates and integers must be converted.
     */
    private function castForMongo(string $key, string $operator, string $value): mixed
    {
        if (Str::endsWith($key, '_at')) {
            $is_whole_day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
                && in_array($operator, ['lte', 'gt']);

            return new Carbon($is_whole_day ? "{$value} 23:59:59" : $value);
        }

        return isset(self::OPERATORS[$operator]) && (string) (int) $value === $value
            ? (int) $value
            : $value;
    }

    /**
     * The column of a filter key, or the join leading to a relation.
     *
     * @throws InvalidQueryFilterException If the key is not declared, or refuses the operator
     */
    private function resolveFilter(string $key, string $operator): string|array
    {
        // Mongo sub-documents: 'data-user_id' targets 'data.user_id'.
        $document = $this->usesMongo() && Str::contains($key, '-') ? $key : null;
        $key = $document ? Str::before($document, '-') : $key;

        $filter = $this->filters[$key]
            ?? throw InvalidQueryFilterException::unknownFilterKey($key);

        if (is_array($filter)) {
            if (in_array($operator, $filter['forbiden'] ?? [])) {
                throw InvalidQueryFilterException::forbiddenOperator($key, $operator);
            }

            $filter = $filter['row'];
        }

        if ($document) {
            return Str::replace('-', '.', $document);
        }

        return is_string($filter) && Str::startsWith($filter, 'relation.')
            ? $this->describeRelation(Str::camel(Str::after($filter, 'relation.')))
            : $filter;
    }
}
