<?php

declare(strict_types=1);

namespace App\Libraries;

class ThumbnailGenerator
{
    private const MAX_SIZE = 480;

    private const WEBP_QUALITY = 80;

    private const JPEG_QUALITY = 85;

    /**
     * Generate a thumbnail from a raster image.
     *
     * Returns generated file information, or null on failure.
     *
     * @return array{
     *     stored_name: string,
     *     extension: string,
     *     mime_type: string,
     *     width: int,
     *     height: int,
     *     file_size: int,
     *     full_path: string
     * }|null
     */
    public function generate(
        string $sourcePath,
        string $destinationDirectory
    ): ?array {
        if (
            ! extension_loaded('gd')
            || ! is_file($sourcePath)
            || ! is_readable($sourcePath)
        ) {
            return null;
        }

        $imageInfo = @getimagesize($sourcePath);

        if ($imageInfo === false) {
            return null;
        }

		$sourceImage = match ($imageInfo['mime'] ?? '') {
			'image/jpeg' => function_exists('imagecreatefromjpeg')
				? @imagecreatefromjpeg($sourcePath)
				: false,

			'image/png' => function_exists('imagecreatefrompng')
				? @imagecreatefrompng($sourcePath)
				: false,

			'image/webp' => function_exists('imagecreatefromwebp')
				? @imagecreatefromwebp($sourcePath)
				: false,

			default => false,
		};

		if (! $sourceImage instanceof \GdImage) {
			return null;
		}

        try {
            // Apply JPEG EXIF orientation when the EXIF extension is available.
            if (
                ($imageInfo['mime'] ?? null) === 'image/jpeg'
                && function_exists('exif_read_data')
            ) {
                $exif = @exif_read_data($sourcePath);

                $orientation = (int) ($exif['Orientation'] ?? 1);

                $orientedImage = $this->applyExifOrientation(
                    $sourceImage,
                    $orientation
                );

                if ($orientedImage === false) {
                    return null;
                }

                if ($orientedImage !== $sourceImage) {
                    imagedestroy($sourceImage);
                    $sourceImage = $orientedImage;
                }
            }

            $sourceWidth  = imagesx($sourceImage);
            $sourceHeight = imagesy($sourceImage);

            if ($sourceWidth < 1 || $sourceHeight < 1) {
                return null;
            }

            // Keep the original aspect ratio and never upscale.
            $scale = min(
                1,
                self::MAX_SIZE / max($sourceWidth, $sourceHeight)
            );

            $width  = max(1, (int) round($sourceWidth * $scale));
            $height = max(1, (int) round($sourceHeight * $scale));

            $thumbnail = imagecreatetruecolor($width, $height);

            if ($thumbnail === false) {
                return null;
            }

            try {
                // Preserve transparency for formats that support alpha.
                imagealphablending($thumbnail, false);
                imagesavealpha($thumbnail, true);

                $transparent = imagecolorallocatealpha(
                    $thumbnail,
                    0,
                    0,
                    0,
                    127
                );

                imagefill($thumbnail, 0, 0, $transparent);

                if (! imagecopyresampled(
                    $thumbnail,
                    $sourceImage,
                    0,
                    0,
                    0,
                    0,
                    $width,
                    $height,
                    $sourceWidth,
                    $sourceHeight
                )) {
                    return null;
                }

                if (! is_dir($destinationDirectory)) {
                    if (
                        ! @mkdir($destinationDirectory, 0755, true)
                        && ! is_dir($destinationDirectory)
                    ) {
                        return null;
                    }
                }

                if (! is_writable($destinationDirectory)) {
                    return null;
                }

                $storedName = bin2hex(random_bytes(16));

                $fullPath = rtrim($destinationDirectory, DIRECTORY_SEPARATOR)
                    . DIRECTORY_SEPARATOR
                    . $storedName;

                // Prefer WebP. Fall back to JPEG if WebP encoding is unavailable
                // or fails at runtime.
                if (
                    function_exists('imagewebp')
                    && @imagewebp(
                        $thumbnail,
                        $fullPath . '.webp',
                        self::WEBP_QUALITY
                    )
                ) {
                    $extension = 'webp';
                    $mimeType  = 'image/webp';
                    $fullPath .= '.webp';
                } else {

                    // Remove an incomplete WebP file before falling back to JPEG.
                    @unlink($fullPath . '.webp');

                    // JPEG does not support transparency, so use a white background.
                    $jpeg = imagecreatetruecolor($width, $height);

                    if ($jpeg === false) {
                        return null;
                    }

                    try {
                        $white = imagecolorallocate($jpeg, 255, 255, 255);
                        imagefill($jpeg, 0, 0, $white);

                        if (! imagecopy(
                            $jpeg,
                            $thumbnail,
                            0,
                            0,
                            0,
                            0,
                            $width,
                            $height
                        )) {
                            return null;
                        }

                        if (! @imagejpeg(
                            $jpeg,
                            $fullPath . '.jpg',
                            self::JPEG_QUALITY
                        )) {
                            @unlink($fullPath . '.jpg');
                            return null;
                        }
                    } finally {
                        imagedestroy($jpeg);
                    }

                    $extension = 'jpg';
                    $mimeType  = 'image/jpeg';
                    $fullPath .= '.jpg';
                }

                if (! is_file($fullPath)) {
                    return null;
                }

                return [
                    'stored_name' => basename($fullPath),
                    'extension'   => $extension,
                    'mime_type'   => $mimeType,
                    'width'       => $width,
                    'height'      => $height,
                    'file_size'   => (int) filesize($fullPath),
                    'full_path'   => $fullPath,
                ];
            } finally {
                imagedestroy($thumbnail);
            }
        } catch (\Throwable $e) {
            return null;
        } finally {
            imagedestroy($sourceImage);
        }
    }

    /**
     * Apply the orientation stored in JPEG EXIF metadata.
     *
     * @param \GdImage $image
     * @return \GdImage|false
     */
    private function applyExifOrientation($image, int $orientation)
    {
        switch ($orientation) {
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;

            case 3:
                return imagerotate($image, 180, 0);

            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);
                break;

            case 5:
                $rotated = imagerotate($image, -90, 0);

                if ($rotated === false) {
                    return false;
                }

                imageflip($rotated, IMG_FLIP_HORIZONTAL);

                return $rotated;

            case 6:
                return imagerotate($image, -90, 0);

            case 7:
                $rotated = imagerotate($image, -90, 0);

                if ($rotated === false) {
                    return false;
                }

                imageflip($rotated, IMG_FLIP_VERTICAL);

                return $rotated;

            case 8:
                return imagerotate($image, 90, 0);
        }

        return $image;
    }
}
