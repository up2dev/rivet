<?php

namespace Rivet\Data\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Rivet\Support\ModelRelations;

/**
 * Copies attributes and BelongsToMany relations from a parent to its children.
 *
 * The model declares its settings in inheritanceModel(): array
 * - 'parent_relation', 'children_relation': 'parent' and 'children' by default;
 * - 'ignored': never copied;
 * - 'associations': [ parent attribute => child attribute ] when names differ;
 * - 'locked' / 'unlocked': attributes the child takes from its parent / all but these;
 * - 'cascaded' / 'uncascaded': attributes the parent pushes to the children that
 *   did not override them / all but these;
 * - 'inherited' / 'uninherited': both locked and cascaded / all but these.
 */
trait InheritanceTrait
{
    protected static function bootInheritanceTrait(): void
    {
        static::saved(function (Model $model) {
            // Read before any other save: it resets the original values.
            $original = $model->getOriginal();
            $settings = $model->inheritanceSettings();

            if ($parent = $model->{$settings['parent_relation']}) {
                self::copyAttributes($parent, $model, 'locked', fn () => true);

                if ($model->isDirty()) {
                    $model->saveQuietly();
                }
            }

            foreach ($model->{$settings['children_relation']} ?? [] as $child) {
                self::copyAttributes($model, $child, 'cascaded',
                    fn (string $attribute, mixed $value) => ($original[$attribute] ?? null) === $value
                );

                // Saving the child cascades to its own children.
                $child->save();
            }
        });
    }

    /**
     * Copy the BelongsToMany relations. Called by CRUD once they are synced.
     */
    public function syncInherit(): void
    {
        $settings = $this->inheritanceSettings();

        if ($parent = $this->{$settings['parent_relation']}) {
            self::copyRelations($parent, $this, 'locked');
        }

        foreach ($this->{$settings['children_relation']} ?? [] as $child) {
            self::copyRelations($this, $child, 'cascaded');
            $child->syncInherit();
        }
    }

    private function inheritanceSettings(): array
    {
        return $this->inheritanceModel() + [
            'parent_relation' => 'parent',
            'children_relation' => 'children',
            'ignored' => [],
            'associations' => [],
        ];
    }

    /**
     * @param  string  $mode  'locked' or 'cascaded'
     * @param  callable(string, mixed): bool  $can_replace  Receives the parent attribute and the child's value
     */
    private static function copyAttributes(
        Model $parent, Model $child, string $mode, callable $can_replace
    ): void {
        $settings = $child->inheritanceSettings();

        foreach ($parent->getAttributes() as $attribute => $value) {
            $target = $settings['associations'][$attribute] ?? $attribute;

            if (
                array_key_exists($target, $child->getAttributes()) &&
                self::isInherited($child, $attribute, $mode) &&
                $can_replace($attribute, $child->$target)
            ) {
                $child->$target = $parent->$attribute;
            }
        }
    }

    private static function copyRelations(Model $parent, Model $child, string $mode): void
    {
        foreach (ModelRelations::all($child, BelongsToMany::class) as $name => $relation) {
            $source = ModelRelations::find($parent, $name, BelongsToMany::class);

            if (
                is_null($source) ||
                ! self::isInherited($child, $name, $mode) ||
                $source->getRelatedPivotKeyName() !== $relation->getRelatedPivotKeyName()
            ) {
                continue;
            }

            $child->$name()->sync($parent->$name()->get()->mapWithKeys(fn (Model $related) => [
                $related->getKey() => $related->pivot->only($relation->getPivotColumns()),
            ])->all());
        }
    }

    private static function isInherited(Model $child, string $name, string $mode): bool
    {
        $settings = $child->inheritanceSettings();
        $ignored = [
            ...$settings['ignored'], $settings['parent_relation'], $settings['children_relation'],
            'id', "{$child->getTable()}_id", $child->{$settings['parent_relation']}()->getForeignKeyName(),
            'created_at', 'updated_at', 'deleted_at',
        ];

        if (in_array($name, $ignored)) {
            return false;
        }

        foreach ([$mode, 'inherited'] as $rule) {
            if (
                in_array($name, $settings[$rule] ?? []) ||
                (isset($settings["un{$rule}"]) && ! in_array($name, $settings["un{$rule}"]))
            ) {
                return true;
            }
        }

        return false;
    }
}
