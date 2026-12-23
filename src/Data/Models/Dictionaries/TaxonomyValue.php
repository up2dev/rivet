<?php

namespace Rivet\Data\Models\Dictionaries;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Rivet\Data\Models\BaseModel;
use Rivet\Database\Factories\Dictionaries\TaxonomyValueFactory;

class TaxonomyValue extends BaseModel
{
    use HasFactory, SoftDeletes;

    public $log_uid = 'TaxonomyValue';

    /**
     * 'taxonomy_id' is set through the relation, from 'taxonomy_uid'.
     */
    protected $fillable = ['uid', 'value', 'order'];

    /**
     * Each taxonomy orders its own values (see OrderTrait).
     */
    protected $order_grouped_by = 'taxonomy_id';

    protected static function newFactory(): Factory
    {
        return TaxonomyValueFactory::new();
    }

    public function taxonomy(): BelongsTo
    {
        return $this->belongsTo(
            Taxonomy::class
        )->without('taxonomyValues')->without('values');
    }

    protected function isOrdered(): Attribute
    {
        return Attribute::get(fn () => (bool) $this->taxonomy?->is_ordered);
    }
}
