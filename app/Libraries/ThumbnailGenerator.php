<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * @deprecated Use ImageVariantGenerator. Retained for integrations using the
 *             v0.7.2 single-thumbnail generator API.
 */
class ThumbnailGenerator
{
    private ImageVariantGenerator $generator;

    public function __construct(?ImageVariantGenerator $generator = null)
    {
        $this->generator = $generator ?? new ImageVariantGenerator();
    }

    /**
     * Generate the preferred thumbnail variant using current image settings.
     *
     * @return array<string, mixed>|null
     */
    public function generate(string $sourcePath, string $destinationDirectory): ?array
    {
        $variants = $this->generator->generate($sourcePath, $destinationDirectory);
        $preferred = $variants['small'] ?? reset($variants);
        return $preferred === false ? null : $preferred;
    }
}
