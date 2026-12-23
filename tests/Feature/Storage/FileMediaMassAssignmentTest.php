<?php

namespace Rivet\Tests\Feature\Storage;

use Rivet\Data\Models\Storage\Media;
use Rivet\Data\Repositories\Storage\FileRepository;
use Rivet\Data\Repositories\Storage\MediaRepository;
use Rivet\Tests\TestCase;

/**
 * Covers $fillable enforcement on File and Media, which directly
 * affects FileController::upload() and Media creation through
 * BaseController's generic 'add' action.
 */
class FileMediaMassAssignmentTest extends TestCase
{
    public function test_media_can_be_created_through_its_repository(): void
    {
        $repo = new MediaRepository;

        $repo->create([
            'uid' => 'AVATAR',
            'name' => 'Avatar',
            'max_chunk' => 1024,
            'mimetype' => 'image/*',
        ]);

        $this->assertSame('AVATAR', $repo->getModel()->uid);
        $this->assertDatabaseHas('media', [
            'uid' => 'AVATAR', 'mimetype' => 'image/*',
        ]);
    }

    /**
     * Mirrors what FileController::upload() actually sends: the plain
     * fields from File::build() plus 'media_uid' (resolved through
     * CRUD's relation-association branch, not the fillable path - see
     * the comment on File::$fillable).
     */
    public function test_file_can_be_created_through_its_repository_linked_to_a_media(): void
    {
        $media = Media::create([
            'uid' => 'DOCUMENT',
            'name' => 'Document',
            'max_chunk' => 1024,
            'mimetype' => 'application/pdf',
        ]);

        $repo = new FileRepository;

        $repo->create([
            'name' => 'report',
            'token' => 'abc123token',
            'extension' => 'pdf',
            'size' => 4096,
            'media_uid' => $media->uid,
        ]);

        $file = $repo->getModel();

        $this->assertSame('report', $file->name);
        $this->assertSame('abc123token', $file->token);
        $this->assertSame($media->id, $file->media_id);
        $this->assertDatabaseHas('files', [
            'token' => 'abc123token', 'media_id' => $media->id,
        ]);
    }
}
