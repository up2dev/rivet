<?php

namespace Rivet\Data\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the 'order' column continuous (1, 2, 3...) when 'is_ordered' is true.
 * $order_grouped_by names the column splitting the rows into separate lists.
 */
trait OrderTrait
{
    protected static function bootOrderTrait(): void
    {
        static::creating(function (Model $model) {
            if ($model->hasOrder()) {
                $model->order ??= $model->orderSiblings()->count() + 1;
            }
        });

        static::created(function (Model $model) {
            if ($model->hasOrder()) {
                $model->orderSiblings()->where('order', '>=', $model->order)->increment('order');
            }
        });

        static::updating(function (Model $model) {
            if (! $model->hasOrder()) {
                return;
            }

            $old = $model->getOriginal('order');
            $model->order ??= $old;

            if ($model->order > $old) {
                $model->orderSiblings()
                    ->where('order', '>', $old)
                    ->where('order', '<=', $model->order)
                    ->decrement('order');
            } elseif ($model->order < $old) {
                $model->orderSiblings()
                    ->where('order', '<', $old)
                    ->where('order', '>=', $model->order)
                    ->increment('order');
            }
        });

        static::deleted(function (Model $model) {
            if (! $model->hasOrder()) {
                return;
            }

            $model->orderSiblings()->where('order', '>', $model->order)->decrement('order');

            // Still exists: soft-deleted.
            if ($model->exists) {
                $model->order = 0;
                $model->saveQuietly();
            }
        });
    }

    private function hasOrder(): bool
    {
        return $this->is_ordered && Schema::hasColumn($this->getTable(), 'order');
    }

    /**
     * The other rows of the same list.
     */
    private function orderSiblings(): Builder
    {
        $group = $this->order_grouped_by ?? null;

        return static::query()
            ->whereKeyNot($this->getKey())
            ->when($group, fn (Builder $query) => $query->where($group, $this->$group));
    }
}
