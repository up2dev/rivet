<?php

namespace Rivet\Data\Models\Storage;

use Illuminate\Contracts\Filesystem\Filesystem as Disk;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File as LocalFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Rivet\Data\Models\BaseModel;
use Rivet\Database\Factories\Storage\FileFactory;
use Rivet\Support\ImageResizer;

/**
 * An uploaded file, stored on the disk under its token. Its resized copies, or
 * variations, are stored next to it: '{token}-{width}-{height}-{c|nc}'.
 */
class File extends BaseModel
{
    use FileTrait, HasFactory, SoftDeletes;

    public $log_uid = 'File';

    /**
     * 'media_id' is set through the relation, from 'media_uid'.
     */
    protected $fillable = ['name', 'token', 'extension', 'size'];

    protected $appends = ['mimetype'];

    protected $hidden = ['deleted_at', 'media_id'];

    private ?int $width = null;

    private ?int $height = null;

    private bool $is_croped = true;

    private int $quality = 95;

    protected static function newFactory(): Factory
    {
        return FileFactory::new();
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class)->without('files');
    }

    /**
     * Null once the file is deleted from the disk.
     */
    protected function mimetype(): Attribute
    {
        return Attribute::get(fn () => is_file($this->original_absolute_path)
            ? LocalFile::mimeType($this->original_absolute_path)
            : null);
    }

    protected function originalAbsolutePath(): Attribute
    {
        return Attribute::get(fn () => self::disk()->path(self::path($this->token)));
    }

    protected function variationAbsolutePath(): Attribute
    {
        return Attribute::get(fn () => $this->findOrCreateVariation());
    }

    /**
     * The path of the file at the requested size, created on first use.
     */
    private function findOrCreateVariation(): string
    {
        $path = $this->original_absolute_path;
        $size = ImageResizer::targetSize($path, $this->width, $this->height);

        if (is_null($size)) {
            return $path;
        }

        [$width, $height] = $size;
        $variation = "{$path}-{$width}-{$height}-".($this->is_croped ? 'c' : 'nc');

        if (is_file($variation)) {
            return $variation;
        }

        // Makes room for the new one.
        $this->prune(max(0, (int) config('storage.max_variations') - 1));

        $is_resized = ImageResizer::resize(
            $path, $variation, $width, $height, $this->is_croped, $this->quality
        );

        return $is_resized ? $variation : $path;
    }

    public function setWidth(int $width): void
    {
        $this->width = $width;
    }

    public function setHeight(int $height): void
    {
        $this->height = $height;
    }

    public function setQuality(int $quality): void
    {
        $this->quality = $quality;
    }

    public function setIsCroped(bool $is_croped): void
    {
        $this->is_croped = $is_croped;
    }

    /**
     * Delete the file and its variations from the disk.
     */
    public function remove(): void
    {
        $this->prune(0);

        self::disk()->delete(self::path($this->token));
    }

    /**
     * Delete the oldest variations.
     *
     * @param  int|null  $keep  'storage.max_variations' by default
     * @return int The number of variations deleted
     */
    public function prune(?int $keep = null): int
    {
        return collect(LocalFile::glob("{$this->original_absolute_path}-*"))
            ->sortByDesc(fn (string $path) => filemtime($path))
            ->skip($keep ?? (int) config('storage.max_variations'))
            ->filter(fn (string $path) => LocalFile::delete($path))
            ->count();
    }

    /**
     * Store a chunk of an upload.
     *
     * @return int The number of chunks received so far
     */
    public static function chunk(string $name, int $order, UploadedFile $file): int
    {
        $directory = self::chunksPath($name);

        $file->storeAs($directory, "chunk-{$order}.tmp", config('storage.disk'));

        return count(self::disk()->files($directory));
    }

    /**
     * Assemble the chunks of an upload.
     *
     * @param  int  $length  The number of chunks
     * @return array{name: string, token: string, size: int}
     */
    public static function build(string $name, int $length, ?string $token = null): array
    {
        $disk = self::disk();
        $directory = self::chunksPath($name);
        $token ??= Str::random(40);
        $target = fopen($disk->path(self::path($token)), 'wb');

        for ($order = 1; $order <= $length; $order++) {
            $chunk = $disk->readStream("{$directory}/chunk-{$order}.tmp");
            stream_copy_to_stream($chunk, $target);
            fclose($chunk);
        }

        fclose($target);
        $disk->deleteDirectory($directory);

        return ['name' => $name, 'token' => $token, 'size' => $disk->size(self::path($token))];
    }

    private static function disk(): Disk
    {
        return Storage::disk(config('storage.disk'));
    }

    private static function path(string $name): string
    {
        return config('storage.dir')."/{$name}";
    }

    /**
     * One folder per user and file name, so that uploads do not mix.
     */
    private static function chunksPath(string $name): string
    {
        return self::path('tmp/'.sha1(auth()->id()."|{$name}"));
    }
}
