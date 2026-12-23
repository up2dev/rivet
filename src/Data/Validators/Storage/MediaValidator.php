<?php

namespace Rivet\Data\Validators\Storage;

use Rivet\Data\Validators\Validator;

class MediaValidator extends Validator
{
    protected $rules = [
        'uid' => ['required', 'string', 'unique:media,uid,:ID:'],
        'name' => ['required', 'string'],
        'comments' => ['nullable', 'string'],
        'mimetype' => ['required', 'string'],
        'max_chunk' => ['required', 'integer', 'min:1', 'max:32767'],
        'min_width' => ['nullable', 'integer', 'min:1', 'max:32767'],
        'max_width' => ['nullable', 'integer', 'min:1', 'max:32767'],
        'min_height' => ['nullable', 'integer', 'min:1', 'max:32767'],
        'max_height' => ['nullable', 'integer', 'min:1', 'max:32767'],
    ];
}
