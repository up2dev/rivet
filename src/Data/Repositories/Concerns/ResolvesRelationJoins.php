<?php

namespace Rivet\Data\Repositories\Concerns;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Rivet\Data\Repositories\CRUD;
use Rivet\Exceptions\ClassResolutionException;
use Rivet\Exceptions\InvalidQueryFilterException;
use Rivet\Support\ModelRelations;

/**
 * Joins the tables of related models, to filter or sort on their columns.
 */
trait ResolvesRelationJoins
{
    /**
     * Describe how to join a relation of this repository's model.
     *
     * @return array{repo: class-string<CRUD>, owner_key: string, target_key: string, pivot?: array}
     *
     * @throws InvalidQueryFilterException If the model has no such relation
     * @throws ClassResolutionException If the related model has no repository
     */
    private function describeRelation(string $name): array
    {
        $relation = ModelRelations::find($this->newModel(), $name)
            ?? throw InvalidQueryFilterException::unknownRelation($name);
        $related = $relation->getRelated()::class;
        $repo = ns_search($related, 'repository')
            ?? throw ClassResolutionException::forTarget($related, 'repository');

        return match (true) {
            $relation instanceof BelongsTo => [
                'repo' => $repo,
                'owner_key' => $relation->getOwnerKeyName(),
                'target_key' => $relation->getForeignKeyName(),
            ],
            $relation instanceof HasOneOrMany => [
                'repo' => $repo,
                'owner_key' => $relation->getForeignKeyName(),
                'target_key' => $relation->getLocalKeyName(),
            ],
            $relation instanceof BelongsToMany => [
                'repo' => $repo,
                'owner_key' => $relation->getRelatedKeyName(),
                'target_key' => $relation->getRelatedPivotKeyName(),
                'pivot' => [
                    'table' => $relation->getTable(),
                    'owner_key' => $relation->getForeignPivotKeyName(),
                    'target_key' => $relation->getParentKeyName(),
                ],
            ],
            default => throw InvalidQueryFilterException::unknownRelation($name),
        };
    }

    /**
     * Join a relation, once per query, and return its repository.
     */
    private function addJoin(array $join, CRUD $repo, ?string $alias = null): CRUD
    {
        $target_repo = new $join['repo'];
        $existing = array_search($join, $this->joins, true);
        $alias ??= $existing ?: "{$target_repo->getTable()}_order";
        $target_repo->setAlias($existing ?: $alias);

        if ($existing !== false) {
            return $target_repo;
        }

        $table = $repo->getAlias() ?? $repo->getTable();

        if (isset($join['pivot'])) {
            $pivot = $join['pivot'];

            $this->query->leftJoin(
                $pivot['table'],
                "{$table}.{$pivot['target_key']}",
                '=',
                "{$pivot['table']}.{$pivot['owner_key']}"
            );

            $table = $pivot['table'];
        }

        $this->joins[$alias] = $join;
        $this->query->leftJoin(
            "{$target_repo->getTable()} AS {$alias}",
            "{$alias}.{$join['owner_key']}",
            '=',
            "{$table}.{$join['target_key']}"
        );

        return $target_repo;
    }
}
