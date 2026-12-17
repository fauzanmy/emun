<?php

declare(strict_types=1);

namespace App\Libraries\Images;

class ImageMetadataExtractor
{
    private const IMAGE_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    /**
     * Extract metadata from the actual image content.
     *
     * @return array{width:int, height:int, format:string}|null
     */
    public function extract(string $path, string $mimeType): ?array
    {
        if (
            ! in_array($mimeType, self::IMAGE_MIME_TYPES, true)
            || ! is_file($path)
            || ! is_readable($path)
        ) {
            return null;
        }

        $info = @getimagesize($path);

        if ($info === false) {
            return null;
        }

        $detectedMime = strtolower((string) ($info['mime'] ?? ''));

        if (
            $detectedMime === ''
            || $detectedMime !== strtolower($mimeType)
        ) {
            return null;
        }

        $width  = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);

        if ($width < 1 || $height < 1) {
            return null;
        }

        $format = match ($detectedMime) {
            'image/jpeg' => 'jpeg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
            default      => '',
        };

        if ($format === '') {
            return null;
        }

        return [
            'width'  => $width,
            'height' => $height,
            'format' => $format,
        ];
    }
}