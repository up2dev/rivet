<?php

namespace Rivet\Data;

use Illuminate\Database\Eloquent\Model;
use Rivet\Exceptions\InvalidQueryFilterException;
use Rivet\Support\ModelRelations;

/**
 * Filters, sort and relations asked by the current request, parsed by
 * QueryStringToConfig and read by the repositories.
 */
class QueryContext
{
    /**
     * @var array<int, array{bitwise: string, target?: string, operator?: string, value?: string, conditions?: array}>
     */
    public array $conditions = [];

    /**
     * @var array<int, array{attribute: string[], order: string}>
     */
    public array $orderBy = [];

    /**
     * @var string[]
     */
    public array $relations = [];

    public bool $distinct = false;

    /**
     * The current request's context, empty outside of an API request.
     */
    public static function current(): self
    {
        $context = app()->bound('request')
            ? request()->attributes->get('query_context')
            : null;

        return $context ?? new self;
    }

    /**
     * The relations to load on a model.
     *
     * @return string[]
     *
     * @throws InvalidQueryFilterException If a name is not a relation of the model
     */
    public function relationsFor(Model $model): array
    {
        foreach ($this->relations as $relation) {
            if (! ModelRelations::pathExists($model, $relation)) {
                throw InvalidQueryFilterException::unknownRelation($relation);
            }
        }

        return $this->relations;
    }
}
