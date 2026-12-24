<?php

namespace Rivet\Tests\Feature\Storage;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Rivet\Data\Models\Storage\File;
use Rivet\Data\Models\Storage\Media;
use Rivet\Http\Controllers\Storage\FileController;
use Rivet\Support\MimeTypes;
use Rivet\Tests\TestCase;

class FileUploadTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->prefix('api/file')->middleware('api')->controller(FileController::class)
            ->group(function ($router) {
                $router->post('upload', 'upload')->middleware('dataValidation:storage.file,rivet');
                $router->get('{token}.{action}', 'stream')
                    ->where(['token' => '[0-9A-z]+', 'action' => 'show|down']);
            });
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['storage.chunk_size' => 1]);
        Media::create([
            'uid' => 'IMAGE', 'name' => 'Image', 'mimetype' => 'image/*', 'max_chunk' => 100, 'max_width' => 500,
        ]);
    }

    public function test_a_file_is_assembled_from_its_chunks(): void
    {
        $content = random_bytes(2500);

        $this->sendChunk($content, 1)->assertOk();
        $this->sendChunk($content, 3)->assertOk();
        $token = $this->sendChunk($content, 2)->assertCreated()->json('data.token');

        Storage::disk('public')->assertExists("rivet_storage/{$token}", $content);
        $this->assertSame(2500, File::firstWhere('token', $token)->size);
        $this->assertSame([], Storage::disk('public')->allFiles('rivet_storage/tmp'));
    }

    public function test_an_extension_refused_by_the_media_is_rejected(): void
    {
        $this->sendChunk('text', 1, 'txt')->assertBadRequest()
            ->assertJsonStructure(['data' => ['fields' => ['meta' => ['extension']]]]);
    }

    public function test_images_are_resized_and_their_oldest_variations_deleted(): void
    {
        config(['storage.max_variations' => 2]);

        foreach (['png', 'jpeg', 'gif', 'webp'] as $type) {
            $file = $this->createImage($type);

            $this->assertSame([100, 100], $this->streamedSize($file, 'width=100&height=100'));
            $this->assertSame([100, 50], $this->streamedSize($file, 'width=100&height=100&croped=0'));
            $this->assertSame([100, 50], $this->streamedSize($file, 'width=100'));
            $this->assertSame([80, 40], $this->streamedSize($file, 'height=40'));
            $this->assertSame([400, 200], $this->streamedSize($file, ''));

            $this->assertCount(2, glob("{$file->original_absolute_path}-*"));
            $file->delete();
            $this->assertCount(0, glob("{$file->original_absolute_path}*"));
        }
    }

    public function test_a_size_outside_of_the_media_limits_is_refused(): void
    {
        $file = $this->createImage('png');

        $this->get("/api/file/{$file->token}.show?width=501")->assertBadRequest();
        $this->get("/api/file/{$file->token}.show?width=0")->assertBadRequest();
    }

    public function test_a_file_is_downloaded_under_its_name(): void
    {
        $file = $this->createImage('png');

        $this->get("/api/file/{$file->token}.down")->assertOk()->assertDownload('photo.png');
    }

    public function test_a_file_of_a_few_bytes_is_shown(): void
    {
        Storage::disk('public')->put('rivet_storage/short', 'ok');
        $this->createFile('short');

        $this->get('/api/file/short.show')->assertOk();
        $this->get('/api/file/short.show?width=10')->assertOk();
    }

    public function test_a_file_missing_from_the_disk_can_still_be_read(): void
    {
        $file = $this->createFile('missing');

        $this->assertNull($file->toArray()['mimetype']);
    }

    private function createFile(string $token): File
    {
        $file = new File(['name' => 'note', 'token' => $token, 'extension' => 'txt', 'size' => 2]);
        $file->media()->associate(Media::first())->save();

        return $file;
    }

    public function test_only_the_exact_token_gives_access_to_a_file(): void
    {
        $file = $this->createImage('png');

        $this->get('/api/file/'.str_repeat('_', strlen($file->token)).'.show')->assertNotFound();
    }

    public function test_mime_types_are_found_by_type_or_extension(): void
    {
        $this->assertSame(['png'], MimeTypes::get('image/png')['image/png']);
        $this->assertSame(['image/jpeg'], array_keys(MimeTypes::get('jpg')));
        $this->assertArrayHasKey('image/gif', MimeTypes::get(['image/*']));
        $this->assertArrayNotHasKey('text/plain', MimeTypes::get('image/*'));
    }

    private function sendChunk(string $content, int $order, string $extension = 'png'): TestResponse
    {
        return $this->post('/api/file/upload', [
            'meta' => [
                'name' => 'photo',
                'size' => strlen($content),
                'length' => (int) ceil(strlen($content) / 1024),
                'extension' => $extension,
                'media_uid' => 'IMAGE',
            ],
            'order' => $order,
            'chunk' => UploadedFile::fake()->createWithContent(
                'blob', substr($content, ($order - 1) * 1024, 1024)
            ),
        ], ['Accept' => 'application/json']);
    }

    private function createImage(string $type): File
    {
        $file = new File(['name' => 'photo', 'token' => "token{$type}", 'extension' => $type, 'size' => 1]);
        $file->media()->associate(Media::first());

        Storage::disk('public')->makeDirectory('rivet_storage');
        ("image{$type}")(imagecreatetruecolor(400, 200), $file->original_absolute_path);

        return tap($file)->save();
    }

    private function streamedSize(File $file, string $query): array
    {
        $response = $this->get("/api/file/{$file->token}.show?{$query}")->assertOk();

        return array_slice(getimagesize($response->baseResponse->getFile()->getPathname()), 0, 2);
    }
}
