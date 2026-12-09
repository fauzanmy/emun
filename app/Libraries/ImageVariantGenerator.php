<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Libraries\ImageEngines\ImageEngineInterface;
use RuntimeException;

class ImageVariantGenerator
{
    private ImageEngineManager $manager;
    private ImageProcessingSettings $settings;

    public function __construct(?ImageEngineManager $manager = null, ?ImageProcessingSettings $settings = null)
    {
        $this->manager = $manager ?? new ImageEngineManager();
        $this->settings = $settings ?? new ImageProcessingSettings();
    }

    /** @return array<string, array<string, mixed>> */
    public function generate(string $sourcePath, string $destinationDirectory): array
    {
        $settings = $this->settings->all();
        $enabled = array_filter($settings['variants'], static fn (array $variant): bool => ! empty($variant['enabled']));
        if ($enabled === []) return [];
        $settings['variants'] = $enabled;
        return $this->manager->generate($sourcePath, $destinationDirectory, $settings);
    }
}
