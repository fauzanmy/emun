<?php

declare(strict_types=1);

namespace App\Libraries\Images;

use Config\Images;

/** Resolves default image configuration with persisted Dashboard overrides. */
class ImageProcessingSettings
{
    /** @var array<string, mixed>|null */
    private static ?array $resolved = null;

    /** @return array<string, mixed> */
    public function all(bool $refresh = false): array
    {
        if (! $refresh && self::$resolved !== null) {
            return self::$resolved;
        }

        $defaults = (new Images())->defaults;
        $settings = [
            'quality'  => setting('Images.quality'),
            'variants' => setting('Images.variants'),
            'sharpen'  => setting('Images.sharpen'),
        ];

        $resolved = $defaults;

        foreach ($settings as $key => $value) {
            if ($value !== null) {
                if (is_array($value) && isset($resolved[$key]) && is_array($resolved[$key])) {
                    $resolved[$key] = array_replace_recursive($resolved[$key], $value);
                } else {
                    $resolved[$key] = $value;
                }
            }
        }

        $resolved = $this->normalize($resolved);
        self::$resolved = $resolved;

        return $resolved;
    }

    /** @param array<string, mixed> $settings */
    public function save(array $settings): void
    {
        if (isset($settings['quality'])) {
            setting()->set('Images.quality', $settings['quality']);
        }

        if (isset($settings['variants'])) {
            setting()->set('Images.variants', $settings['variants']);
        }

        if (array_key_exists('sharpen', $settings)) {
            setting()->set('Images.sharpen', (bool) $settings['sharpen']);
        }

        self::$resolved = null;
    }

    /** @param array<string, mixed> $settings
     *  @return array<string, mixed>
     */
    private function normalize(array $settings): array
    {
        $qualitySettings = is_array($settings['quality'] ?? null) ? $settings['quality'] : [];
        foreach (['webp', 'jpeg'] as $format) {
            $quality = filter_var($qualitySettings[$format] ?? 85, FILTER_VALIDATE_INT);
            $qualitySettings[$format] = max(1, min(100, $quality === false ? 85 : $quality));
        }
        $settings['quality'] = $qualitySettings;

        $defaults = (new Images())->defaults;
        $variantSettings = is_array($settings['variants'] ?? null) ? $settings['variants'] : [];
        $settings['variants'] = [];
        foreach (['small', 'medium', 'large'] as $variant) {
            $variantOptions = is_array($variantSettings[$variant] ?? null) ? $variantSettings[$variant] : [];
            $options = array_replace($defaults['variants'][$variant], $variantOptions);
            $settings['variants'][$variant] = [
                'enabled' => (bool) $options['enabled'],
                'width'   => max(1, min(4096, (int) $options['width'])),
                'height'  => max(1, min(4096, (int) $options['height'])),
                'crop'    => (bool) $options['crop'],
            ];
        }

        $settings['sharpen'] = (bool) ($settings['sharpen'] ?? true);
        $settings['engine'] = 'auto';
        $settings['fallback'] = true;
        $settings['format'] = 'webp';

        return $settings;
    }
}
