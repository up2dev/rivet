<?php

namespace Rivet\Data\Validators\Storage;

use Illuminate\Support\Arr;
use Rivet\Data\Models\Storage\Media;
use Rivet\Data\Validators\Validator;
use Rivet\Support\MimeTypes;

/**
 * Validates a chunk against its own metadata and against its Media.
 */
class FileValidator extends Validator
{
    protected $rules = [
        'meta.name' => ['string', 'required'],
        'meta.size' => ['integer', 'required'],
        'meta.extension' => ['string', 'required'],
        'meta.length' => ['integer', 'required'],
        'chunk' => ['file', 'required'],
        'order' => ['integer', 'required', 'min:1', 'lte:meta.length'],
        'meta.media_uid' => ['string', 'required', 'exists:media,uid'],
    ];

    public function __construct(array $fields, ?int $uid = null)
    {
        $chunk_kb = (int) config('storage.chunk_size');
        $chunk_size = $chunk_kb * 1024;
        $meta = $fields['meta'] ?? [];

        if (isset($meta['size'])) {
            $this->rules['meta.length'][] = 'size:'.ceil((int) $meta['size'] / $chunk_size);
        }

        if (isset($meta['length'], $fields['order'])) {
            // Every chunk is full, except the last one.
            $is_last = (int) $meta['length'] === (int) $fields['order'];
            $this->rules['chunk'][] = $is_last ? "max:{$chunk_kb}" : "size:{$chunk_kb}";
        }

        if ($media = Media::firstWhere('uid', $meta['media_uid'] ?? null)) {
            $this->rules['meta.size'][] = 'max:'.$chunk_size * $media->max_chunk;
            $this->rules['meta.extension'][] = 'in:'.implode(
                ',', Arr::flatten(MimeTypes::get($media->mimetype))
            );
        }

        parent::__construct($fields, $uid);
    }
}
