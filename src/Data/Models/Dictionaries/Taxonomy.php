<?php

namespace Rivet\Data\Models\Dictionaries;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Rivet\Data\Models\BaseModel;
use Rivet\Database\Factories\Dictionaries\TaxonomyFactory;

class Taxonomy extends BaseModel
{
    use HasFactory, SoftDeletes;

    public $log_uid = 'Taxonomy';

    protected $fillable = ['uid', 'name', 'is_ordered'];

    protected $hidden = ['deleted_at'];

    protected function casts(): array
    {
        return [
            'is_ordered' => 'boolean',
        ];
    }

    protected static function newFactory(): Factory
    {
        return TaxonomyFactory::new();
    }

    public function taxonomyValues(): HasMany
    {
        return $this->hasMany(TaxonomyValue::class)->without('taxonomy');
    }

    public function values(): HasMany
    {
        return $this->taxonomyValues()->orderBy('order');
    }
}
