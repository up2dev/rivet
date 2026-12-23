<?php

namespace Rivet\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Rivet\Data\Models\BaseModel;

class WidgetCategory extends BaseModel
{
    public $log_uid = null;

    protected $fillable = ['name'];

    public function widgets(): HasMany
    {
        return $this->hasMany(Widget::class, 'category_id');
    }
}
