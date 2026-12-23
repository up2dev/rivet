<?php

return [
    // A local disk of config/filesystems.php, and the folder used on it.
    'disk' => env('STORAGE_DISK', 'public'),
    'dir' => env('STORAGE_DIR', 'rivet_storage'),

    // Size of the upload chunks, in KB.
    'chunk_size' => env('STORAGE_CHUNK_SIZE', 1024),

    // Resized copies kept for each image.
    'max_variations' => env('STORAGE_MAX_VARIATIONS', 10),

    // File or URL in Apache's mime.types format.
    'mimetypes_src' => env('STORAGE_MIMETYPES_SRC', __DIR__.'/../resources/mime.types'),
];
