<?php

namespace Rivet\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Rivet\Data\Models\BaseModel;

/**
 * 'secret_internal_flag' is deliberately not fillable.
 */
class Widget extends BaseModel
{
    public $log_uid = null;

    protected $fillable = ['name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(WidgetCategory::class);
    }
}
