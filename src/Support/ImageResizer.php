<?php

namespace Rivet\Support;

use Imagick;

/**
 * Resizes the images supported by GD or, failing that, by Imagick.
 */
class ImageResizer
{
    private const GD_TYPES = [
        IMAGETYPE_JPEG => 'jpeg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp',
    ];

    /**
     * The size of an image once resized. A missing dimension follows the ratio.
     *
     * @return array{int, int}|null Null if the file is not an image or keeps its size
     */
    public static function targetSize(string $path, ?int $width, ?int $height): ?array
    {
        if (! $width && ! $height) {
            return null;
        }

        // Raises a notice on a file of a few bytes.
        $size = @getimagesize($path);

        if ($size === false) {
            return null;
        }

        [$source_width, $source_height] = $size;

        $target = [
            $width ?: max(1, (int) round($height * $source_width / $source_height)),
            $height ?: max(1, (int) round($width * $source_height / $source_width)),
        ];

        return $target === [$source_width, $source_height] ? null : $target;
    }

    /**
     * Fill the target size, cropping the edges, or fit inside it without cropping.
     *
     * @return bool False if no extension supports this image
     */
    public static function resize(
        string $source, string $target, int $width, int $height, bool $crop = true, int $quality = 95
    ): bool {
        [$source_width, $source_height, $type] = getimagesize($source);
        $scales = [$width / $source_width, $height / $source_height];

        if ($crop) {
            // Part of the source with the target's ratio, centered.
            $crop_width = (int) round($width / max($scales));
            $crop_height = (int) round($height / max($scales));
        } else {
            [$crop_width, $crop_height] = [$source_width, $source_height];
            $width = max(1, (int) round($source_width * min($scales)));
            $height = max(1, (int) round($source_height * min($scales)));
        }

        $x = intdiv($source_width - $crop_width, 2);
        $y = intdiv($source_height - $crop_height, 2);

        if (extension_loaded('gd') && isset(self::GD_TYPES[$type]) && (imagetypes() & self::gdFlag($type))) {
            $image = imagecreatetruecolor($width, $height);
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagecopyresampled(
                $image, imagecreatefromstring(file_get_contents($source)),
                0, 0, $x, $y, $width, $height, $crop_width, $crop_height
            );

            return match ($type) {
                IMAGETYPE_JPEG => imagejpeg($image, $target, $quality),
                IMAGETYPE_PNG => imagepng($image, $target),
                IMAGETYPE_GIF => imagegif($image, $target),
                IMAGETYPE_WEBP => imagewebp($image, $target, $quality),
            };
        }

        if (extension_loaded('imagick')) {
            $image = new Imagick($source);
            $image->cropImage($crop_width, $crop_height, $x, $y);
            $image->scaleImage($width, $height);
            $image->setImageCompressionQuality($quality);

            return $image->writeImage($target);
        }

        return false;
    }

    private static function gdFlag(int $type): int
    {
        return constant('IMG_'.strtoupper(self::GD_TYPES[$type]));
    }
}
