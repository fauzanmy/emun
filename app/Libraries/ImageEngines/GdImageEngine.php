<?php

declare(strict_types=1);

namespace App\Libraries\ImageEngines;

use RuntimeException;
use Throwable;

class GdImageEngine implements ImageEngineInterface
{
    private const MAX_SOURCE_DIMENSION = 10000;
    private const MAX_SOURCE_PIXELS = 24_000_000;
    private const MEMORY_BYTES_PER_PIXEL = 8;
    private const MEMORY_RESERVE_BYTES = 8 * 1024 * 1024;

    public function name(): string { return 'gd'; }

    public function isAvailable(): bool
    {
        return extension_loaded('gd') && function_exists('imagecreatetruecolor');
    }

    public function generateVariants(string $sourcePath, string $destinationDirectory, array $settings): array
    {
        if (! $this->isAvailable() || ! is_file($sourcePath) || ! is_readable($sourcePath)) {
            throw new RuntimeException('GD engine or readable image source is unavailable.');
        }

        $info = @getimagesize($sourcePath);
        if ($info === false) {
            throw new RuntimeException('Source is not a supported raster image.');
        }

        $mime = strtolower((string) ($info['mime'] ?? ''));
        $sourceWidth = (int) ($info[0] ?? 0);
        $sourceHeight = (int) ($info[1] ?? 0);
        if (
            $sourceWidth < 1 || $sourceHeight < 1
            || $sourceWidth > self::MAX_SOURCE_DIMENSION
            || $sourceHeight > self::MAX_SOURCE_DIMENSION
            || $sourceWidth > intdiv(self::MAX_SOURCE_PIXELS, $sourceHeight)
            || ! $this->hasEnoughMemory($sourceWidth, $sourceHeight)
        ) {
            throw new RuntimeException('Source image exceeds safe processing limits.');
        }

        $source = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($sourcePath) : false,
            'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($sourcePath) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false,
            default => false,
        };

        if (! $source instanceof \GdImage) {
            throw new RuntimeException('GD cannot decode this image format.');
        }

        try {
            if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                $exif = @exif_read_data($sourcePath);
                $oriented = $this->orient($source, (int) ($exif['Orientation'] ?? 1));
                if ($oriented === false) {
                    throw new RuntimeException('Unable to apply JPEG EXIF orientation.');
                }
                if ($oriented !== $source) {
                    imagedestroy($source);
                    $source = $oriented;
                }
            }

            if (! is_dir($destinationDirectory) && ! @mkdir($destinationDirectory, 0700, true) && ! is_dir($destinationDirectory)) {
                throw new RuntimeException('Unable to create image output directory.');
            }

            $results = [];
            foreach (($settings['variants'] ?? []) as $variant => $options) {
                if (empty($options['enabled'])) {
                    continue;
                }

                $rendered = $this->renderVariant($source, $options, $settings);
                if ($rendered === null) {
                    throw new RuntimeException('GD failed to resize the ' . $variant . ' variant.');
                }

                [$image, $width, $height] = $rendered;
                try {
                    $file = $this->encode($image, $destinationDirectory, $width, $height, $settings);
                    if ($file === null) {
                        throw new RuntimeException('GD failed to encode the ' . $variant . ' variant.');
                    }
                    $results[$variant] = $file;
                } finally {
                    imagedestroy($image);
                }
            }

            return $results;
        } finally {
            if ($source instanceof \GdImage) {
                imagedestroy($source);
            }
        }
    }

    /** @return array{0:\GdImage,1:int,2:int}|null */
    private function renderVariant(\GdImage $source, array $options, array $settings): ?array
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $targetWidth = max(1, (int) $options['width']);
        $targetHeight = max(1, (int) $options['height']);
        $crop = ! empty($options['crop']);

        if ($crop) {
            $ratio = max($targetWidth / $sourceWidth, $targetHeight / $sourceHeight);
            $cropWidth = min($sourceWidth, (int) floor($targetWidth / $ratio));
            $cropHeight = min($sourceHeight, (int) floor($targetHeight / $ratio));
            $srcX = (int) floor(($sourceWidth - $cropWidth) / 2);
            $srcY = (int) floor(($sourceHeight - $cropHeight) / 2);
            $scale = min(1, $targetWidth / $cropWidth, $targetHeight / $cropHeight);
            $width = max(1, (int) round($cropWidth * $scale));
            $height = max(1, (int) round($cropHeight * $scale));
        } else {
            $srcX = 0; $srcY = 0; $cropWidth = $sourceWidth; $cropHeight = $sourceHeight;
            $scale = min(1, $targetWidth / $sourceWidth, $targetHeight / $sourceHeight);
            $width = max(1, (int) round($sourceWidth * $scale));
            $height = max(1, (int) round($sourceHeight * $scale));
        }

        $output = imagecreatetruecolor($width, $height);
        if (! $output instanceof \GdImage) {
            return null;
        }
        imagealphablending($output, false);
        imagesavealpha($output, true);
        $transparent = imagecolorallocatealpha($output, 0, 0, 0, 127);
        imagefill($output, 0, 0, $transparent);

        if (! imagecopyresampled($output, $source, 0, 0, $srcX, $srcY, $width, $height, $cropWidth, $cropHeight)) {
            imagedestroy($output);
            return null;
        }

        if (! empty($settings['sharpen']) && $width >= 3 && $height >= 3 && function_exists('imageconvolution')) {
            @imageconvolution($output, [[0, -1, 0], [-1, 5, -1], [0, -1, 0]], 1, 0);
        }

        return [$output, $width, $height];
    }

    /** @return array<string, mixed>|null */
    private function encode(\GdImage $image, string $directory, int $width, int $height, array $settings): ?array
    {
        $base = bin2hex(random_bytes(16));
        $webp = $directory . DIRECTORY_SEPARATOR . $base . '.webp';
        $jpeg = $directory . DIRECTORY_SEPARATOR . $base . '.jpg';
        $webpQuality = (int) ($settings['quality']['webp'] ?? 85);
        $jpegQuality = (int) ($settings['quality']['jpeg'] ?? 85);

        if (function_exists('imagewebp') && @imagewebp($image, $webp, $webpQuality) && is_file($webp) && filesize($webp) > 0) {
            return ['stored_name' => basename($webp), 'extension' => 'webp', 'mime_type' => 'image/webp', 'width' => $width, 'height' => $height, 'full_path' => $webp, 'engine' => 'gd'];
        }
        @unlink($webp);

        if (! function_exists('imagejpeg')) {
            return null;
        }
        $flattened = imagecreatetruecolor($width, $height);
        if (! $flattened instanceof \GdImage) {
            return null;
        }
        try {
            $white = imagecolorallocate($flattened, 255, 255, 255);
            imagefill($flattened, 0, 0, $white);
            imagecopy($flattened, $image, 0, 0, 0, 0, $width, $height);
            if (! @imagejpeg($flattened, $jpeg, $jpegQuality) || ! is_file($jpeg) || filesize($jpeg) < 1) {
                @unlink($jpeg);
                return null;
            }
        } finally {
            imagedestroy($flattened);
        }
        return ['stored_name' => basename($jpeg), 'extension' => 'jpg', 'mime_type' => 'image/jpeg', 'width' => $width, 'height' => $height, 'full_path' => $jpeg, 'engine' => 'gd'];
    }

    private function orient(\GdImage $image, int $orientation): \GdImage|false
    {
        return match ($orientation) {
            2 => (imageflip($image, IMG_FLIP_HORIZONTAL) ? $image : false),
            3 => $this->rotateTransparent($image, 180),
            4 => (imageflip($image, IMG_FLIP_VERTICAL) ? $image : false),
            5 => $this->rotateFlip($image, -90, IMG_FLIP_HORIZONTAL),
            6 => $this->rotateTransparent($image, -90),
            7 => $this->rotateFlip($image, -90, IMG_FLIP_VERTICAL),
            8 => $this->rotateTransparent($image, 90),
            default => $image,
        };
    }

    private function rotateFlip(\GdImage $image, int $angle, int $flip): \GdImage|false
    {
        $rotated = $this->rotateTransparent($image, $angle);
        if ($rotated === false) return false;
        imageflip($rotated, $flip);
        return $rotated;
    }

    private function rotateTransparent(\GdImage $image, int $angle): \GdImage|false
    {
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        return imagerotate($image, $angle, $transparent);
    }

    private function hasEnoughMemory(int $width, int $height): bool
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '' || $limit === '-1') return true;
        $unit = strtolower(substr($limit, -1));
        $value = (float) $limit;
        $bytes = (int) ($value * match ($unit) { 'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1 });
        return ($width * $height * self::MEMORY_BYTES_PER_PIXEL + self::MEMORY_RESERVE_BYTES) <= ($bytes - memory_get_usage(true));
    }
}
