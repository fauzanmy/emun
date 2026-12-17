<?php

declare(strict_types=1);

namespace App\Libraries\Images\Engines;

interface ImageEngineInterface
{
    public function name(): string;

    public function isAvailable(): bool;

    /**
     * Decode the source once and generate enabled variants sequentially.
     *
     * @param array<string, mixed> $settings
     * @return array<string, array<string, mixed>> keyed by variant name
     */
    public function generateVariants(
        string $sourcePath,
        string $destinationDirectory,
        array $settings
    ): array;
}
