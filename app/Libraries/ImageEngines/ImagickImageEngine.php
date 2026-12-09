<?php

declare(strict_types=1);

namespace App\Libraries\ImageEngines;

use Imagick;
use ImagickException;
use RuntimeException;

class ImagickImageEngine implements ImageEngineInterface
{
    public function name(): string { return 'imagick'; }

    public function isAvailable(): bool
    {
        return extension_loaded('imagick') && class_exists(Imagick::class);
    }

    public function generateVariants(string $sourcePath, string $destinationDirectory, array $settings): array
    {
        if (! $this->isAvailable() || ! is_file($sourcePath) || ! is_readable($sourcePath)) {
            throw new RuntimeException('Imagick engine or readable image source is unavailable.');
        }

        $this->applyResourceLimits();
        $probe = new Imagick();
        try {
            $probe->pingImage($sourcePath);
            $probeWidth = $probe->getImageWidth();
            $probeHeight = $probe->getImageHeight();
            if ($probeWidth < 1 || $probeHeight < 1 || $probeWidth > 10000 || $probeHeight > 10000 || ($probeWidth * $probeHeight) > 24_000_000) {
                throw new RuntimeException('Source image exceeds safe processing limits.');
            }
        } finally {
            $probe->clear();
            $probe->destroy();
        }

        $source = new Imagick();
        try {
            $source->readImage($sourcePath);
            if ($source->getNumberImages() > 1) {
                $source->setIteratorIndex(0);
                $first = $source->getImage();
                $source->clear();
                $source = $first;
            }
            $source->autoOrientImage();
            $source->setImagePage(0, 0, 0, 0);
            $width = $source->getImageWidth();
            $height = $source->getImageHeight();
            if ($width < 1 || $height < 1 || $width > 10000 || $height > 10000 || ($width * $height) > 24_000_000) {
                throw new RuntimeException('Source image exceeds safe processing limits.');
            }

            if (! is_dir($destinationDirectory) && ! @mkdir($destinationDirectory, 0700, true) && ! is_dir($destinationDirectory)) {
                throw new RuntimeException('Unable to create image output directory.');
            }

            $results = [];
            foreach (($settings['variants'] ?? []) as $variant => $options) {
                if (empty($options['enabled'])) continue;
                $image = clone $source;
                try {
                    $this->resize($image, $options);
                    if (! empty($settings['sharpen']) && $image->getImageWidth() >= 3 && $image->getImageHeight() >= 3) {
                        $image->sharpenImage(0, 0.35);
                    }
                    $file = $this->encode($image, $destinationDirectory, $settings);
                    if ($file === null) throw new RuntimeException('Imagick failed to encode the ' . $variant . ' variant.');
                    $results[$variant] = $file;
                } finally {
                    $image->clear();
                    $image->destroy();
                }
            }
            return $results;
        } catch (ImagickException $e) {
            throw new RuntimeException('Imagick failed to process the source image.', 0, $e);
        } finally {
            $source->clear();
            $source->destroy();
        }
    }

    private function applyResourceLimits(): void
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            $limit = 128 * 1024 * 1024;
        } else {
            $unit = strtolower(substr($raw, -1));
            $value = (float) $raw;
            $bytes = (int) ($value * match ($unit) {
                'g' => 1024 ** 3,
                'm' => 1024 ** 2,
                'k' => 1024,
                default => 1,
            });
            $limit = max(16 * 1024 * 1024, min(128 * 1024 * 1024, (int) floor($bytes * 0.60)));
        }

        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, $limit);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, $limit);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_DISK, 256 * 1024 * 1024);
    }

    private function resize(Imagick $image, array $options): void
    {
        $sourceWidth = $image->getImageWidth();
        $sourceHeight = $image->getImageHeight();
        $targetWidth = max(1, (int) $options['width']);
        $targetHeight = max(1, (int) $options['height']);

        if (! empty($options['crop'])) {
            $ratio = max($targetWidth / $sourceWidth, $targetHeight / $sourceHeight);
            $cropWidth = min($sourceWidth, (int) floor($targetWidth / $ratio));
            $cropHeight = min($sourceHeight, (int) floor($targetHeight / $ratio));
            $x = (int) floor(($sourceWidth - $cropWidth) / 2);
            $y = (int) floor(($sourceHeight - $cropHeight) / 2);
            $image->cropImage($cropWidth, $cropHeight, $x, $y);
            $scale = min(1, $targetWidth / $cropWidth, $targetHeight / $cropHeight);
        } else {
            $scale = min(1, $targetWidth / $sourceWidth, $targetHeight / $sourceHeight);
        }

        $width = max(1, (int) round($image->getImageWidth() * $scale));
        $height = max(1, (int) round($image->getImageHeight() * $scale));
        if ($width !== $image->getImageWidth() || $height !== $image->getImageHeight()) {
            $image->resizeImage($width, $height, Imagick::FILTER_LANCZOS, 1, true);
        }
        $image->setImagePage(0, 0, 0, 0);
    }

    /** @return array<string, mixed>|null */
    private function encode(Imagick $image, string $directory, array $settings): ?array
    {
        $base = bin2hex(random_bytes(16));
        $webpPath = $directory . DIRECTORY_SEPARATOR . $base . '.webp';
        $jpegPath = $directory . DIRECTORY_SEPARATOR . $base . '.jpg';
        $webpQuality = (int) ($settings['quality']['webp'] ?? 85);
        $jpegQuality = (int) ($settings['quality']['jpeg'] ?? 85);

        if (in_array('WEBP', array_map('strtoupper', Imagick::queryFormats('WEBP')), true)) {
            $webp = clone $image;
            try {
                $webp->setImageFormat('webp');
                $webp->setImageCompressionQuality($webpQuality);
                $webp->stripImage();
                if ($webp->writeImage($webpPath) && is_file($webpPath) && filesize($webpPath) > 0) {
                    return ['stored_name' => basename($webpPath), 'extension' => 'webp', 'mime_type' => 'image/webp', 'width' => $webp->getImageWidth(), 'height' => $webp->getImageHeight(), 'full_path' => $webpPath, 'engine' => 'imagick'];
                }
            } finally {
                $webp->clear();
                $webp->destroy();
            }
        }
        @unlink($webpPath);

        $jpeg = clone $image;
        try {
            $jpeg->setImageBackgroundColor('white');
            if ($jpeg->getImageAlphaChannel()) {
                $jpeg->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            }
            $jpeg->setImageFormat('jpeg');
            $jpeg->setImageCompression(Imagick::COMPRESSION_JPEG);
            $jpeg->setImageCompressionQuality($jpegQuality);
            $jpeg->stripImage();
            if (! $jpeg->writeImage($jpegPath) || ! is_file($jpegPath) || filesize($jpegPath) < 1) {
                @unlink($jpegPath);
                return null;
            }
            return ['stored_name' => basename($jpegPath), 'extension' => 'jpg', 'mime_type' => 'image/jpeg', 'width' => $jpeg->getImageWidth(), 'height' => $jpeg->getImageHeight(), 'full_path' => $jpegPath, 'engine' => 'imagick'];
        } finally {
            $jpeg->clear();
            $jpeg->destroy();
        }
    }
}
