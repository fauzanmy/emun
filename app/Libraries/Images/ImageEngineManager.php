<?php

declare(strict_types=1);

namespace App\Libraries\Images;

use App\Libraries\Images\Engines\GdImageEngine;
use App\Libraries\Images\Engines\ImagickImageEngine;
use App\Libraries\Images\Engines\ImageEngineInterface;
use RuntimeException;
use Throwable;

class ImageEngineManager
{
    private ImageEngineInterface $gd;
    private ImageEngineInterface $imagick;

    public function __construct(?ImageEngineInterface $gd = null, ?ImageEngineInterface $imagick = null)
    {
        $this->gd = $gd ?? new GdImageEngine();
        $this->imagick = $imagick ?? new ImagickImageEngine();
    }

    /** @return array<string, array<string, mixed>> */
    public function generate(string $sourcePath, string $destinationDirectory, array $settings): array
    {
        $engine = (string) ($settings['engine'] ?? 'auto');
        $preferred = $engine === 'gd' ? $this->gd : ($engine === 'imagick' ? $this->imagick : ($this->imagick->isAvailable() ? $this->imagick : $this->gd));
        $fallback = $preferred === $this->gd ? $this->imagick : $this->gd;

        if (! $preferred->isAvailable()) {
            if (! empty($settings['fallback']) && $fallback->isAvailable()) {
                $preferred = $fallback;
                $fallback = $preferred === $this->gd ? $this->imagick : $this->gd;
            } else {
                throw new RuntimeException('No supported image processing engine is available.');
            }
        }

        try {
            return $preferred->generateVariants($sourcePath, $destinationDirectory, $settings);
        } catch (Throwable $e) {
            if (empty($settings['fallback']) || ! $fallback->isAvailable()) {
                throw $e;
            }
            // Each engine owns its temporary outputs; remove partial outputs before retrying.
            foreach (glob(rtrim($destinationDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                if (is_file($file)) @unlink($file);
            }
            return $fallback->generateVariants($sourcePath, $destinationDirectory, $settings);
        }
    }
}
