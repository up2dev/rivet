<?php

namespace Rivet\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Relations of a model, recognised by the return type of their method.
 *
 * Relation names may come from the client (?with=, ?sort=): only methods
 * declaring a Relation return type are ever called.
 */
class ModelRelations
{
    /**
     * @param  class-string<Relation>  $type
     */
    public static function find(Model $model, string $name, string $type = Relation::class): ?Relation
    {
        if (! method_exists($model, $name)) {
            return null;
        }

        return self::isRelation(new ReflectionMethod($model, $name), $type)
            ? $model->newInstance()->$name()
            : null;
    }

    /**
     * @param  class-string<Relation>  $type
     * @return array<string, Relation>
     */
    public static function all(Model $model, string $type = Relation::class): array
    {
        $relations = [];

        foreach ((new ReflectionClass($model))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (self::isRelation($method, $type)) {
                $relations[$method->getName()] = $model->newInstance()->{$method->getName()}();
            }
        }

        return $relations;
    }

    /**
     * Whether a dotted path ('roles.permissions') only goes through relations.
     */
    public static function pathExists(Model $model, string $path): bool
    {
        foreach (explode('.', $path) as $name) {
            $relation = self::find($model, $name);

            if (is_null($relation)) {
                return false;
            }

            $model = $relation->getRelated();
        }

        return true;
    }

    private static function isRelation(ReflectionMethod $method, string $type): bool
    {
        $return_type = $method->getReturnType();

        return $method->isPublic()
            && ! $method->isStatic()
            && $method->getNumberOfRequiredParameters() === 0
            && $return_type instanceof ReflectionNamedType
            && is_a($return_type->getName(), $type, true);
    }
}
