<?php

namespace Rivet\Data\Models\Storage;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Rivet\Data\Models\BaseModel;
use Rivet\Database\Factories\Storage\MediaFactory;

class Media extends BaseModel
{
    use HasFactory, SoftDeletes;

    public $log_uid = 'Media';

    protected $fillable = [
        'uid', 'name', 'comments', 'max_chunk', 'mimetype',
        'min_width', 'max_width', 'min_height', 'max_height',
    ];

    protected $hidden = ['deleted_at'];

    protected static function newFactory(): Factory
    {
        return MediaFactory::new();
    }

    public function files(): HasMany
    {
        return $this->hasMany(File::class)->without('media');
    }
}
