<?php

namespace Rivet\Data\Models\Storage;

/**
 * Deletes the stored file along with its row.
 */
trait FileTrait
{
    protected static function bootFileTrait(): void
    {
        static::deleting(fn (File $file) => $file->remove());
    }
}
