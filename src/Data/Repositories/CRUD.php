<?php

namespace Rivet\Data\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use MongoDB\Laravel\Connection;
use Rivet\Data\Models\InheritanceTrait;
use Rivet\Data\QueryContext;
use Rivet\Data\Repositories\Concerns\BuildsFilterConditions;
use Rivet\Data\Repositories\Concerns\ResolvesRelationJoins;
use Rivet\Data\Repositories\Concerns\ScopesQueryToUser;
use Rivet\Data\Repositories\Concerns\SortsQuery;
use Rivet\Exceptions\ClassResolutionException;
use Rivet\Exceptions\InvalidQueryFilterException;
use Rivet\Support\ModelRelations;

/**
 * Generic repository: finds its model by naming convention and provides
 * the eight CRUD verbs, with filters, sort and per-user scoping.
 */
abstract class CRUD
{
    use BuildsFilterConditions;
    use ResolvesRelationJoins;
    use ScopesQueryToUser;
    use SortsQuery;

    protected $model_class = '';

    /**
     * The model handled by the last read, create, update or delete.
     */
    protected ?Model $model = null;

    protected string $table;

    /**
     * The models returned by the last all() or mass action.
     */
    protected ?Collection $collection = null;

    protected ?Paginator $paginator = null;

    protected Builder $query;

    /**
     * BelongsToMany relations synced on save: name => key identifying the
     * related rows in the payload.
     *
     * @var array<string, string>
     */
    protected array $nn_relations = [];

    /**
     * Keys usable in ?filters=: a column ('name' => 'title'), a relation
     * ('category' => 'relation.category'), or [ 'row' => ..., 'forbiden' =>
     * [ operators ] ] to refuse some operators.
     *
     * @var array<string, string|array>
     */
    protected $filters = [];

    /**
     * Joins already added to the current query, by alias.
     */
    protected array $joins = [];

    protected ?string $alias = null;

    /**
     * @throws ClassResolutionException If no model matches the naming convention
     */
    public function __construct(?string $model_class = null)
    {
        $model_class ??= ns_search(static::class, 'model');

        if (is_null($model_class)) {
            throw ClassResolutionException::forTarget(static::class, 'model');
        }

        $this->model_class = $model_class;
        $this->model = new $model_class;
        $this->table = $this->model->getTable();
        $this->query = $this->freshQuery();

        foreach (ModelRelations::all($this->model, BelongsToMany::class) as $name => $relation) {
            $this->setNNRelation(Str::kebab($name), $relation->getRelatedKeyName());
        }
    }

    /**
     * Save the fields into the model. To be overridden to add some logic
     * around defaultRegister().
     */
    protected function register(array $fields): bool
    {
        return $this->defaultRegister($fields);
    }

    /**
     * List the items matching the request, paginated unless the limit is 0.
     */
    public function all(): Paginator|Collection|array
    {
        $this->setQuery();
        $this->setQueryLimiters();

        $limit = (int) config('paginator.limit');

        if ($limit === 0) {
            return $this->collection = (clone $this->query)->get();
        }

        $this->paginator = $this->query->paginate(
            $limit, ['*'], 'page', (int) config('paginator.page')
        );
        $this->collection = Collection::make($this->paginator->items());

        return $this->paginator;
    }

    public function read(int $uid): ?Model
    {
        return $this->model = $this->findScoped($uid);
    }

    public function create(array $fields): bool
    {
        $this->model = new $this->model_class;
        $this->setQueryLimiters($fields);

        $is_saved = $this->register($fields);

        if ($is_saved) {
            $this->loadRelations($this->model);
        }

        return $is_saved;
    }

    /**
     * @param  array<int, array>  $items
     */
    public function massCreate(array $items): ?Collection
    {
        $this->collection = new Collection;

        foreach ($items as $fields) {
            $this->create($fields);
            $this->collection->add($this->model);
        }

        return $this->collection;
    }

    /**
     * @return bool False if the item does not exist or belongs to another user
     */
    public function update(array $fields, int $uid): bool
    {
        $this->model = $this->findScoped($uid);

        if (is_null($this->model)) {
            return false;
        }

        // The owner of a row cannot be changed by its own user.
        if ($this->isScopedToUser()) {
            unset($fields[config('crud.user_fk')]);
        }

        return $this->register($fields);
    }

    /**
     * @param  array<int, array>  $items  Each one with its 'id'
     */
    public function massUpdate(array $items): Collection
    {
        $this->collection = new Collection;

        foreach ($items as $fields) {
            if ($this->update(Arr::except($fields, 'id'), $fields['id'])) {
                $this->collection->add($this->model);
            }
        }

        return $this->collection;
    }

    /**
     * @return bool False if the item does not exist or belongs to another user
     */
    public function delete(array $fields, int $uid): bool
    {
        $this->model = $this->findScoped($uid);

        return $this->model?->delete() === true;
    }

    /**
     * Delete the given items or, without items, those matching ?filters=.
     * Nothing is deleted when neither is given.
     *
     * @param  array<int, array{id: int}>|null  $items
     */
    public function massDelete(?array $items = null): Collection
    {
        if (empty($items) && ! empty(QueryContext::current()->conditions)) {
            $this->setQuery();
            $this->setQueryLimiters();

            $items = (clone $this->query)->get()->map->only('id')->all();
        }

        $this->collection = new Collection;

        foreach ($items ?? [] as $fields) {
            if ($this->delete(Arr::except($fields, 'id'), $fields['id'])) {
                $this->collection->add($this->model);
            }
        }

        return $this->collection;
    }

    public function getModelClass(): ?string
    {
        return $this->model_class;
    }

    public function getModelClassName(): ?string
    {
        return class_basename($this->model_class);
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function getModel(): ?Model
    {
        return $this->model;
    }

    public function getCollection(): ?Collection
    {
        return $this->collection;
    }

    public function getPaginator(): ?Paginator
    {
        return $this->paginator;
    }

    public function getFilters(): array
    {
        return $this->filters;
    }

    public function setNNRelation(string $relation, string $register_key): void
    {
        $this->nn_relations[$relation] = $register_key;
    }

    /**
     * @return array<string, string>
     */
    public function getNNRelations(): array
    {
        return $this->nn_relations;
    }

    /**
     * Build the list query from the request's QueryContext.
     */
    protected function setQuery(): Builder
    {
        $context = QueryContext::current();

        // Always a new builder: a repository may run several queries.
        $this->query = $this->freshQuery();
        $this->joins = [];

        if ($context->distinct) {
            $this->query->distinct();
        }

        if (! empty($context->conditions)) {
            $this->query->where(
                fn (Builder $query) => $this->addConditions($query, $context->conditions)
            );
        }

        foreach ($context->orderBy as $order) {
            $this->addOrder($order['attribute'], $order['order']);
        }

        return $this->query->with($this->relationsToLoad($this->newModel()));
    }

    /**
     * Fill the model with the fields matching its columns, associate its
     * BelongsTo relations ('category_id', 'media_uid'...), save it and sync
     * its BelongsToMany relations.
     */
    protected function defaultRegister(array $fields): bool
    {
        $attributes = [];
        $columns = $this->usesMongo() ? null : Schema::getColumnListing($this->table);

        foreach ($fields as $field => $value) {
            if (preg_match('/^(.+)_(u?id)$/', $field, $match)) {
                $this->associate(Str::camel($match[1]), $match[2], $value);
            } elseif (
                ! array_key_exists($field, $this->nn_relations) &&
                (is_null($columns) || in_array($field, $columns))
            ) {
                $attributes[$field] = $value;
            }
        }

        $is_saved = $this->model->fill($attributes)->save();

        $this->syncRelations($fields);

        if (in_array(InheritanceTrait::class, class_uses_recursive($this->model))) {
            $this->model->syncInherit();
        }

        return $is_saved;
    }

    protected function setAlias(string $alias): string
    {
        return $this->alias = $alias;
    }

    protected function getAlias(): ?string
    {
        return $this->alias;
    }

    protected function usesMongo(): bool
    {
        return $this->newModel()->getConnection() instanceof Connection;
    }

    private function newModel(): Model
    {
        return new $this->model_class;
    }

    /**
     * Relation paths loadable through ?with= on this resource. Empty by
     * default: a relation is exposed only when a repository lists it here, so
     * a forgotten relation stays closed instead of leaking. Listing a nested
     * path ('company.sites') also exposes its parents ('company').
     *
     * @return string[]
     */
    protected function exposedRelations(): array
    {
        return [];
    }

    /**
     * Load the requested relations on a model read outside of the repository.
     */
    public function loadRelations(Model $model): Model
    {
        return $model->loadMissing($this->relationsToLoad($model));
    }

    /**
     * The requested relations kept to those exposedRelations() allows. A
     * requested path is allowed when it equals an exposed path or is one of
     * its parents; anything else is dropped silently, whether it exists or
     * not. Only the kept paths are then checked against the model.
     *
     * @return string[]
     */
    private function relationsToLoad(Model $model): array
    {
        $exposed = array_map(
            fn (string $path): array => array_map('strtolower', explode('.', $path)),
            $this->exposedRelations(),
        );

        $allowed = array_values(array_filter(
            QueryContext::current()->relations,
            function (string $path) use ($exposed): bool {
                $segments = array_map('strtolower', explode('.', $path));

                foreach ($exposed as $exposedSegments) {
                    if (array_slice($exposedSegments, 0, count($segments)) === $segments) {
                        return true;
                    }
                }

                return false;
            },
        ));

        foreach ($allowed as $path) {
            if (! ModelRelations::pathExists($model, $path)) {
                throw InvalidQueryFilterException::unknownRelation($path);
            }
        }

        return $allowed;
    }

    private function freshQuery(): Builder
    {
        return $this->usesMongo()
            ? $this->model_class::select()
            : $this->model_class::selectRaw("{$this->table}.*");
    }

    private function findScoped(int $uid): ?Model
    {
        $this->query = $this->freshQuery();
        $this->setQueryLimiters();
        $this->query->with($this->relationsToLoad($this->newModel()));

        return (clone $this->query)->find($uid);
    }

    private function associate(string $name, string $key, mixed $value): void
    {
        if (is_null(ModelRelations::find($this->model, $name, BelongsTo::class))) {
            return;
        }

        $relation = $this->model->$name();

        if (is_null($value)) {
            $relation->dissociate();
        } else {
            $relation->associate($relation->getRelated()::firstWhere($key, $value));
        }
    }

    /**
     * Replace the related rows of every BelongsToMany present in the fields.
     * Each row is found by the relation's key or by its 'uid'; the values
     * matching a column of the pivot table are stored in it.
     */
    private function syncRelations(array $fields): void
    {
        foreach (array_intersect_key($this->nn_relations, $fields) as $name => $key) {
            $association = Str::camel($name);
            $relation = $this->model->$association();
            $pivot_columns = array_diff(
                Schema::getColumnListing($relation->getTable()),
                [$relation->getForeignPivotKeyName(), $relation->getRelatedPivotKeyName(), 'id', 'uid', $key]
            );
            $values = [];

            foreach ($fields[$name] as $row) {
                $row_key = array_key_exists($key, $row) ? $key : 'uid';
                $related = $relation->getRelated()::where($row_key, $row[$row_key])->firstOrFail();

                $values[$related->getKey()] = Arr::only($row, $pivot_columns);
            }

            $relation->sync($values);
            $this->model->load($association);
        }
    }
}
