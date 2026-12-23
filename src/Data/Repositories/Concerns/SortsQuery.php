<?php

namespace Rivet\Data\Repositories\Concerns;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Rivet\Data\Repositories\CRUD;
use Rivet\Exceptions\InvalidQueryFilterException;

/**
 * ?sort=: orders the query by a column, or by a column of a related model.
 */
trait SortsQuery
{
    /**
     * @param  string[]  $path  Relations to go through, then the column
     *
     * @throws InvalidQueryFilterException If the column is hidden from the model's JSON
     */
    private function addOrder(array $path, string $direction, ?CRUD $repo = null): void
    {
        $repo ??= $this;

        if (count($path) > 1) {
            $relation = $repo->describeRelation(Str::camel(array_shift($path)));

            $this->addOrder($path, $direction, $this->addJoin($relation, $repo));

            return;
        }

        $column = $path[0];

        if (in_array($column, $repo->newModel()->getHidden())) {
            throw InvalidQueryFilterException::unknownSortKey($column);
        }

        if (! $this->usesMongo() && Schema::hasColumn($repo->getTable(), $column)) {
            $column = ($repo->getAlias() ?? $repo->getTable()).".{$column}";
        }

        $this->query->orderBy($column, $direction);
    }
}
