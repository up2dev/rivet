<?php

namespace Rivet\Tests\Feature\Storage;

use Illuminate\Support\Facades\Storage;
use Rivet\Data\Models\Storage\File;
use Rivet\Data\Models\Storage\Media;
use Rivet\Tests\TestCase;

/**
 * Deleting a File also deletes the stored file.
 */
class FileCleanupOnDeleteTest extends TestCase
{
    public function test_deleting_a_file_removes_its_physical_file_from_disk(): void
    {
        Storage::fake(config('storage.disk'));

        $media = Media::create([
            'uid' => 'DOCUMENT',
            'name' => 'Document',
            'max_chunk' => 1024,
            'mimetype' => 'application/pdf',
        ]);

        $token = 'cleanup-test-token';
        $relative_path = config('storage.dir')."/{$token}";

        Storage::disk(config('storage.disk'))->put($relative_path, 'content');

        $file = new File([
            'name' => 'report',
            'token' => $token,
            'extension' => 'pdf',
            'size' => 7,
        ]);
        $file->media()->associate($media);
        $file->save();

        $this->assertTrue(
            Storage::disk(config('storage.disk'))->exists($relative_path)
        );

        $file->delete();

        Storage::disk(config('storage.disk'))->assertMissing($relative_path);
    }
}
